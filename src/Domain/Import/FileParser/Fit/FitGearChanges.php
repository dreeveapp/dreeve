<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Fit;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Shifting\ActivityDrivetrainUsage;
use App\Domain\Activity\Shifting\ActivityDrivetrainUsages;
use App\Domain\Activity\Shifting\DrivetrainPosition;
use App\Infrastructure\Serialization\Input;

/**
 * @phpstan-type GearChange array{timeOffset: int, front: array{0: ?int, 1: ?int}, rear: array{0: ?int, 1: ?int}}
 */
final readonly class FitGearChanges
{
    private const int FIT_EVENT_FRONT_GEAR_CHANGE = 42;
    private const int FIT_EVENT_REAR_GEAR_CHANGE = 43;

    /**
     * @param list<GearChange> $gearChanges
     */
    private function __construct(
        private array $gearChanges,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $eventMessages
     */
    public static function fromEventMessages(
        array $eventMessages,
        int $startTimestamp,
    ): self {
        return new self(self::gearChanges(
            eventMessages: $eventMessages,
            startTimestamp: $startTimestamp,
        ));
    }

    /**
     * @param array<int, mixed> $timeStream
     */
    public function toDrivetrainUsages(
        array $timeStream,
        ActivityId $activityId,
    ): ActivityDrivetrainUsages {
        if ([] === $this->gearChanges) {
            return ActivityDrivetrainUsages::empty();
        }

        $gears = $this->countShifts();
        $this->attributeRecordedTime(
            gears: $gears,
            timeStream: $timeStream,
        );

        $drivetrainUsages = ActivityDrivetrainUsages::empty();
        foreach ($gears as $position => $perGearNumber) {
            ksort($perGearNumber);
            foreach ($perGearNumber as $gearNumber => $gear) {
                $drivetrainUsages->add(ActivityDrivetrainUsage::create(
                    activityId: $activityId,
                    position: DrivetrainPosition::from($position),
                    gearNumber: $gearNumber,
                    teeth: $gear['teeth'],
                    timeInSeconds: $gear['timeInSeconds'],
                    shiftCount: $gear['shiftCount'],
                ));
            }
        }

        return $drivetrainUsages;
    }

    /**
     * @param list<array<string, mixed>> $eventMessages
     *
     * @return list<GearChange>
     */
    private static function gearChanges(array $eventMessages, int $startTimestamp): array
    {
        $gearChanges = [];
        foreach ($eventMessages as $eventMessage) {
            $fields = Input::from($eventMessage);
            $event = $fields->roundedInt('event');
            if (self::FIT_EVENT_FRONT_GEAR_CHANGE !== $event && self::FIT_EVENT_REAR_GEAR_CHANGE !== $event) {
                continue; // @codeCoverageIgnore
            }
            if (null === $timestamp = $fields->roundedInt('timestamp')) {
                continue; // @codeCoverageIgnore
            }

            $gearChanges[] = [
                'timeOffset' => $timestamp - $startTimestamp,
                'front' => [$fields->roundedInt('front_gear_num'), $fields->roundedInt('front_gear')],
                'rear' => [$fields->roundedInt('rear_gear_num'), $fields->roundedInt('rear_gear')],
            ];
        }

        usort($gearChanges, static fn (array $a, array $b): int => $a['timeOffset'] <=> $b['timeOffset']);

        return self::fillFrontGearGaps($gearChanges);
    }

    /**
     * @param list<GearChange> $gearChanges
     *
     * @return list<GearChange>
     */
    private static function fillFrontGearGaps(array $gearChanges): array
    {
        $chainring = null;
        foreach ($gearChanges as $gearChange) {
            if (null !== $gearChange['front'][1]) {
                $chainring = $gearChange['front'];
                break;
            }
        }

        $filled = [];
        foreach ($gearChanges as $gearChange) {
            if (null !== $gearChange['front'][1]) {
                $chainring = $gearChange['front'];
            }

            $filled[] = [
                'timeOffset' => $gearChange['timeOffset'],
                'front' => $chainring ?? [null, null],
                'rear' => $gearChange['rear'],
            ];
        }

        return $filled;
    }

    /**
     * @return array<string, array<int, array{teeth: int, timeInSeconds: int, shiftCount: int}>>
     */
    private function countShifts(): array
    {
        $gears = [];
        foreach ([DrivetrainPosition::FRONT, DrivetrainPosition::REAR] as $position) {
            $previousGearNumber = null;
            foreach ($this->gearChanges as $gearChange) {
                [$gearNumber, $teeth] = $gearChange[$position->value];
                if (null === $gearNumber || null === $teeth) {
                    continue; // @codeCoverageIgnore
                }

                $gears[$position->value][$gearNumber] ??= ['teeth' => $teeth, 'timeInSeconds' => 0, 'shiftCount' => 0];
                if (null !== $previousGearNumber && $gearNumber !== $previousGearNumber) {
                    ++$gears[$position->value][$gearNumber]['shiftCount'];
                }
                $previousGearNumber = $gearNumber;
            }
        }

        return $gears;
    }

    /**
     * @param array<string, array<int, array{teeth: int, timeInSeconds: int, shiftCount: int}>> $gears
     * @param array<int, mixed>                                                                 $timeStream
     */
    private function attributeRecordedTime(array &$gears, array $timeStream): void
    {
        $timeOffsets = array_values(array_filter($timeStream, is_int(...)));
        sort($timeOffsets);

        $index = 0;
        foreach ($timeOffsets as $timeOffset) {
            while (isset($this->gearChanges[$index + 1]) && $this->gearChanges[$index + 1]['timeOffset'] <= $timeOffset) {
                ++$index;
            }
            if ($this->gearChanges[$index]['timeOffset'] > $timeOffset) {
                continue; // @codeCoverageIgnore
            }

            foreach ([DrivetrainPosition::FRONT, DrivetrainPosition::REAR] as $position) {
                [$gearNumber] = $this->gearChanges[$index][$position->value];
                if (null === $gearNumber || !isset($gears[$position->value][$gearNumber])) {
                    continue; // @codeCoverageIgnore
                }
                ++$gears[$position->value][$gearNumber]['timeInSeconds'];
            }
        }
    }
}
