<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes;

use App\Domain\Activity\WorkoutType;
use App\Infrastructure\CQRS\Query\Response;

final readonly class FindBestEffortWorkoutTypesResponse implements Response
{
    public function __construct(
        /** @var list<WorkoutType> */
        private array $workoutTypes,
    ) {
    }

    /**
     * @return list<WorkoutType>
     */
    public function getWorkoutTypes(): array
    {
        return $this->workoutTypes;
    }
}
