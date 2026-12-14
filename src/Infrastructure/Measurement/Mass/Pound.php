<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Mass;

use App\Infrastructure\Measurement\ConvertableToUnitSystem;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class Pound implements Weight, ConvertableToUnitSystem
{
    use ProvideMeasurementUnit;

    public const float FACTOR_TO_KG = 0.45359237;

    public function getSymbol(): string
    {
        return 'lb';
    }

    public function toKilogram(): Kilogram
    {
        return Kilogram::from($this->value * self::FACTOR_TO_KG);
    }

    public function toUnitSystem(UnitSystem $unitSystem): Pound|Kilogram
    {
        if (UnitSystem::IMPERIAL === $unitSystem) {
            return $this;
        }

        return $this->toKilogram();
    }
}
