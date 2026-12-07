<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityTypeRepository;
use App\Domain\Activity\ActivityTypes;
use App\Domain\Activity\BestEffort\FindBestEfforts\FindBestEfforts;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypeRepository;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Measurement\Length\ConvertableToMeter;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\Time\DateRange;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class BestEffortsCalculator
{
    private const int HISTORY_SIZE = 10;

    public function __construct(
        private QueryBus $queryBus,
        private SportTypeRepository $sportTypeRepository,
        private ActivityTypeRepository $activityTypeRepository,
        private Clock $clock,
    ) {
    }

    public function calculate(?WorkoutType $workoutType = null): BestEfforts
    {
        $response = $this->queryBus->ask(new FindBestEfforts(
            workoutType: $workoutType,
        ));
        $startDateTimePerActivity = $response->getStartDateTimePerActivity();

        $periodBoundaries = [];
        foreach (BestEffortPeriod::cases() as $period) {
            $periodBoundaries[$period->value] = $this->boundariesFor(
                $period->getDateRange($this->clock->now())
            );
        }

        $bestEffortPerPeriod = [];

        foreach ($response->getBestEfforts() as $bestEffort) {
            $sportType = $bestEffort->getSportType()->value;
            $distanceInMeter = $bestEffort->getDistanceInMeter()->toInt();
            $startDateTime = $startDateTimePerActivity[(string) $bestEffort->getActivityId()];

            foreach ($periodBoundaries as $periodValue => [$from, $till]) {
                if (isset($bestEffortPerPeriod[$periodValue][$sportType][$distanceInMeter])) {
                    continue;
                }
                if ($startDateTime->isBefore($from)) {
                    continue; // @codeCoverageIgnore
                }
                if ($startDateTime->isAfter($till)) {
                    continue; // @codeCoverageIgnore
                }
                $bestEffortPerPeriod[$periodValue][$sportType][$distanceInMeter] = $bestEffort;
            }
        }

        $sportTypesPerPeriod = $this->buildSportTypesPerPeriod($bestEffortPerPeriod);

        return BestEfforts::create(
            bestEffortPerPeriod: $bestEffortPerPeriod,
            periods: array_values(array_filter(
                BestEffortPeriod::cases(),
                fn (BestEffortPeriod $period): bool => isset($bestEffortPerPeriod[$period->value])
            )),
            sportTypesPerPeriod: $sportTypesPerPeriod,
            activityTypes: $this->buildActivityTypes($sportTypesPerPeriod),
        );
    }

    public function calculateHistory(
        ActivityType $activityType,
        ConvertableToMeter $distance,
        ?WorkoutType $workoutType = null,
    ): BestEffortHistory {
        $response = $this->queryBus->ask(new FindBestEfforts(
            activityType: $activityType,
            distance: $distance,
            workoutType: $workoutType,
        ));

        $topPerSportType = [];
        foreach ($response->getBestEfforts() as $bestEffort) {
            $sportType = $bestEffort->getSportType()->value;
            if (count($topPerSportType[$sportType] ?? []) >= self::HISTORY_SIZE) {
                continue;
            }
            $topPerSportType[$sportType][] = $bestEffort;
        }

        return BestEffortHistory::create(
            sportTypes: $this->sportTypeRepository->findAll()->filter(
                fn (SportType $sportType): bool => isset($topPerSportType[$sportType->value])
            ),
            topPerSportType: $topPerSportType,
        );
    }

    /**
     * @param array<string, array<string, array<int, ActivityBestEffort>>> $bestEffortPerPeriod
     *
     * @return array<string, array<string, SportTypes>>
     */
    private function buildSportTypesPerPeriod(array $bestEffortPerPeriod): array
    {
        $importedSportTypes = $this->sportTypeRepository->findAll();

        $sportTypesPerPeriod = [];
        foreach (BestEffortPeriod::cases() as $period) {
            foreach ($importedSportTypes as $sportType) {
                if (empty($bestEffortPerPeriod[$period->value][$sportType->value])) {
                    continue;
                }
                $activityType = $sportType->getActivityType();
                $sportTypesPerPeriod[$period->value][$activityType->value] ??= SportTypes::empty();
                $sportTypesPerPeriod[$period->value][$activityType->value]->add($sportType);
            }
        }

        return $sportTypesPerPeriod;
    }

    /**
     * @param array<string, array<string, SportTypes>> $sportTypesPerPeriod
     */
    private function buildActivityTypes(array $sportTypesPerPeriod): ActivityTypes
    {
        $activityTypes = ActivityTypes::empty();
        foreach ($this->activityTypeRepository->findAll() as $activityType) {
            foreach ($sportTypesPerPeriod as $sportTypesPerActivityType) {
                if (!isset($sportTypesPerActivityType[$activityType->value])) {
                    continue;
                }
                $activityTypes->add($activityType);
                break;
            }
        }

        return $activityTypes;
    }

    /**
     * @return array{SerializableDateTime, SerializableDateTime}
     */
    private function boundariesFor(DateRange $dateRange): array
    {
        return [
            SerializableDateTime::fromString($dateRange->getFrom()->format('Y-m-d 00:00:00')),
            SerializableDateTime::fromString($dateRange->getTill()->format('Y-m-d 23:59:59')),
        ];
    }
}
