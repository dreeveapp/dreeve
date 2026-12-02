<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Gpx;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Import\FileParser\SportTypeName;

final readonly class GpxSportType
{
    /**
     * Strava GPX exports write a numeric activity type id in <type>. Only
     * community-confirmed codes are mapped; unknown codes fall back to a workout.
     *
     * @var array<int, SportType>
     */
    private const array STRAVA_NUMERIC_TYPES = [
        1 => SportType::RIDE,
        4 => SportType::HIKE,
        9 => SportType::RUN,
        10 => SportType::WALK,
    ];

    private function __construct(
        private string $gpxType,
    ) {
    }

    public static function fromString(string $gpxType): self
    {
        return new self($gpxType);
    }

    public function toSportType(): SportType
    {
        if (ctype_digit($this->gpxType)) {
            return self::STRAVA_NUMERIC_TYPES[(int) $this->gpxType] ?? SportType::WORKOUT;
        }

        return SportTypeName::fromString($this->gpxType)->toSportType() ?? SportType::WORKOUT;
    }
}
