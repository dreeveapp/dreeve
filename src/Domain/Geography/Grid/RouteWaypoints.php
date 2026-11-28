<?php

declare(strict_types=1);

namespace App\Domain\Geography\Grid;

use App\Infrastructure\ValueObject\Geography\GeoMath;

final readonly class RouteWaypoints
{
    /**
     * @param list<int> $waypoints
     */
    private function __construct(
        private array $waypoints,
    ) {
    }

    /**
     * @param list<int> $waypoints
     */
    public static function fromArray(array $waypoints): self
    {
        return new self($waypoints);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @return list<int>
     */
    public function toArray(): array
    {
        return $this->waypoints;
    }

    public function isEmpty(): bool
    {
        return [] === $this->waypoints;
    }

    public function maxDistanceInMeterTo(self $other): float
    {
        $theirs = $other->toArray();
        if (count($theirs) !== count($this->waypoints)) {
            return INF;
        }

        $distances = [];
        $counter = count($this->waypoints);
        for ($i = 0; $i < $counter; $i += 2) {
            $distances[] = GeoMath::haversineDistance(
                lat1: $this->waypoints[$i] / 100_000,
                lon1: $this->waypoints[$i + 1] / 100_000,
                lat2: $theirs[$i] / 100_000,
                lon2: $theirs[$i + 1] / 100_000,
            );
        }

        if ([] === $distances) {
            return INF;
        }

        return max($distances);
    }
}
