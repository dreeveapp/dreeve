<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\MediaLocation;

use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\ValueObject\Geography\Coordinate;

final readonly class LocationSuggestion
{
    private function __construct(
        private Coordinate $coordinate,
        private Kilometer $distance,
        private LocationSuggestionConfidence $confidence,
        private string $reasoning,
    ) {
    }

    public static function create(
        Coordinate $coordinate,
        Kilometer $distance,
        LocationSuggestionConfidence $confidence,
        string $reasoning,
    ): self {
        return new self(
            coordinate: $coordinate,
            distance: $distance,
            confidence: $confidence,
            reasoning: $reasoning,
        );
    }

    public function getCoordinate(): Coordinate
    {
        return $this->coordinate;
    }

    public function getDistance(): Kilometer
    {
        return $this->distance;
    }

    public function getConfidence(): LocationSuggestionConfidence
    {
        return $this->confidence;
    }

    public function getReasoning(): string
    {
        return $this->reasoning;
    }
}
