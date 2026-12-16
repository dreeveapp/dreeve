<?php

declare(strict_types=1);

namespace App\Domain\Media;

enum MediaItemDirectory: string
{
    case ACTIVITIES = 'activities';
    case ACTIVITY_COLLECTIONS = 'activity-collections';
    case CHALLENGES = 'challenges';
    case GEAR = 'gear';
    case GEAR_MAINTENANCE = 'gear-maintenance';

    public function isPubliclyServable(): bool
    {
        return self::ACTIVITIES !== $this;
    }
}
