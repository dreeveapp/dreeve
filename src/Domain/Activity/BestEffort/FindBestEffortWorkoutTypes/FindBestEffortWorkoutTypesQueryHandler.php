<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\CQRS\Query\Query;
use App\Infrastructure\CQRS\Query\QueryHandler;
use App\Infrastructure\CQRS\Query\Response;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final readonly class FindBestEffortWorkoutTypesQueryHandler implements QueryHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param Query<Response> $query
     */
    public function handle(Query $query): Response
    {
        assert($query instanceof FindBestEffortWorkoutTypes);
        $activityType = $query->getActivityType();
        $sportTypes = SportTypes::thatSupportsBestEfforts()->filter(
            fn (SportType $sportType): bool => !$activityType instanceof ActivityType || $sportType->getActivityType() === $activityType
        );

        $workoutTypes = $this->connection->executeQuery(
            <<<SQL
                SELECT DISTINCT Activity.workoutType
                FROM ActivityBestEffort
                INNER JOIN Activity ON ActivityBestEffort.activityId = Activity.activityId
                WHERE ActivityBestEffort.sportType IN (:sportTypes)
                AND Activity.workoutType IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM json_each(Activity.excludedFrom) WHERE json_each.value = :excludedFrom)
            SQL,
            [
                'sportTypes' => $sportTypes->toValues(),
                'excludedFrom' => ActivityExclusion::BEST_EFFORTS->value,
            ],
            [
                'sportTypes' => ArrayParameterType::STRING,
            ]
        )->fetchFirstColumn();

        return new FindBestEffortWorkoutTypesResponse(array_values(array_filter(
            WorkoutType::cases(),
            fn (WorkoutType $workoutType): bool => in_array($workoutType->value, $workoutTypes, true),
        )));
    }
}
