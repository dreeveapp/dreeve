<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Fit;

use App\Infrastructure\Serialization\Input;

final readonly class FitNikeSession
{
    private const float KM_PER_HOUR_FACTOR = 3.6;
    private const float STEPS_PER_STRIDE = 2.0;
    private const float TOLERANCE = 0.1;
    private const array SPEED_FIELDS = ['avg_speed', 'enhanced_avg_speed', 'max_speed', 'enhanced_max_speed'];
    private const array CADENCE_FIELDS = ['avg_cadence', 'max_cadence'];

    /**
     * @param array<string, mixed> $fields
     */
    private function __construct(
        private array $fields,
    ) {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function fromMessage(array $fields): self
    {
        $input = Input::from($fields);
        $totalTimerTime = $input->float('total_timer_time') ?? 0.0;
        if ($totalTimerTime <= 0.0) {
            return new self($fields);
        }

        $averageSpeed = $input->float('enhanced_avg_speed') ?? $input->float('avg_speed');
        $totalDistance = $input->float('total_distance');
        if (null !== $averageSpeed && null !== $totalDistance
            && self::isMultipleOf(
                value: $averageSpeed,
                reference: $totalDistance / $totalTimerTime,
                factor: self::KM_PER_HOUR_FACTOR,
            )) {
            foreach (self::SPEED_FIELDS as $field) {
                if (null !== $speed = $input->float($field)) {
                    $fields[$field] = $speed / self::KM_PER_HOUR_FACTOR;
                }
            }
        }

        $averageCadence = $input->float('avg_cadence');
        $totalCycles = $input->float('total_cycles');
        if (null !== $averageCadence && null !== $totalCycles
            && self::isMultipleOf(
                value: $averageCadence,
                reference: $totalCycles / ($totalTimerTime / 60),
                factor: self::STEPS_PER_STRIDE,
            )) {
            foreach (self::CADENCE_FIELDS as $field) {
                if (null !== $cadence = $input->float($field)) {
                    $fields[$field] = $cadence / self::STEPS_PER_STRIDE;
                }
            }
        }

        return new self($fields);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->fields;
    }

    private static function isMultipleOf(float $value, float $reference, float $factor): bool
    {
        if ($reference <= 0.0) {
            return false;
        }

        return abs($value / $reference - $factor) <= $factor * self::TOLERANCE;
    }
}
