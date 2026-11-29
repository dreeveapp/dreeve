<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\MediaLocation;

final readonly class MediaItemLocationAnswer
{
    public function __construct(
        private ?float $distanceInKm,
        private LocationSuggestionConfidence $confidence,
        private string $reasoning,
    ) {
    }

    public function getDistanceInKm(): ?float
    {
        return $this->distanceInKm;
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
