<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes;

use App\Domain\Activity\ActivityType;
use App\Infrastructure\CQRS\Query\Query;

/**
 * @implements Query<\App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes\FindBestEffortWorkoutTypesResponse>
 */
final readonly class FindBestEffortWorkoutTypes implements Query
{
    public function __construct(
        private ?ActivityType $activityType = null,
    ) {
    }

    public function getActivityType(): ?ActivityType
    {
        return $this->activityType;
    }
}
