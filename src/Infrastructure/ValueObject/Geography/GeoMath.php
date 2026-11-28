<?php

declare(strict_types=1);

namespace App\Infrastructure\ValueObject\Geography;

final readonly class GeoMath
{
    private const float EARTH_RADIUS_IN_METERS = 6371000.0;

    public static function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLon = deg2rad($lon2 - $lon1);

        $a = sin($deltaLat / 2.0) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($deltaLon / 2.0) ** 2;

        return self::EARTH_RADIUS_IN_METERS * 2.0 * atan2(sqrt($a), sqrt(1.0 - clamp($a, 0.0, 1.0)));
    }

    public static function distanceToSegment(
        float $latitude,
        float $longitude,
        float $fromLatitude,
        float $fromLongitude,
        float $toLatitude,
        float $toLongitude,
    ): float {
        $longitudeScale = cos(deg2rad($latitude));
        $deltaX = ($toLongitude - $fromLongitude) * $longitudeScale;
        $deltaY = $toLatitude - $fromLatitude;
        $lengthSquared = $deltaX ** 2 + $deltaY ** 2;
        $projection = $lengthSquared > 0.0
            ? clamp(((($longitude - $fromLongitude) * $longitudeScale) * $deltaX + ($latitude - $fromLatitude) * $deltaY) / $lengthSquared, 0.0, 1.0)
            : 0.0;

        return self::haversineDistance(
            lat1: $latitude,
            lon1: $longitude,
            lat2: $fromLatitude + $projection * ($toLatitude - $fromLatitude),
            lon2: $fromLongitude + $projection * ($toLongitude - $fromLongitude),
        );
    }

    public static function semicirclesToDegrees(float $semicircles): float
    {
        return $semicircles * 180 / 2 ** 31;
    }
}
