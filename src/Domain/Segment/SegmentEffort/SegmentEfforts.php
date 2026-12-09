<?php

declare(strict_types=1);

namespace App\Domain\Segment\SegmentEffort;

use App\Infrastructure\ValueObject\Collection;

/**
 * @extends Collection<SegmentEffort>
 */
final class SegmentEfforts extends Collection
{
    public function getItemClassName(): string
    {
        return SegmentEffort::class;
    }

    public function getBestEffort(): ?SegmentEffort
    {
        if (!$bestEffort = $this->getFirst()) {
            return null;
        }

        foreach ($this as $segmentEffort) {
            if ($segmentEffort->getElapsedTimeInSeconds() >= $bestEffort->getElapsedTimeInSeconds()) {
                continue;
            }
            $bestEffort = $segmentEffort;
        }

        return $bestEffort;
    }

    public function getFastestPerActivity(): self
    {
        $fastestPerActivity = [];
        foreach ($this as $segmentEffort) {
            $activityId = (string) $segmentEffort->getActivityId();
            if (isset($fastestPerActivity[$activityId])
                && $fastestPerActivity[$activityId]->getElapsedTimeInSeconds() <= $segmentEffort->getElapsedTimeInSeconds()) {
                continue;
            }
            $fastestPerActivity[$activityId] = $segmentEffort;
        }

        return self::fromArray(array_values($fastestPerActivity));
    }
}
