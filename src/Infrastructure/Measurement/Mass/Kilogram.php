<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Mass;

use App\Infrastructure\Measurement\ConvertableToUnitSystem;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class Kilogram implements Weight, ConvertableToUnitSystem
{
    use ProvideMeasurementUnit;

    public function getSymbol(): string
    {
        return 'kg';
    }

    public function toPound(): Pound
    {
        return Pound::from($this->value / Pound::FACTOR_TO_KG);
    }

    public function toKilogram(): Kilogram
    {
        return $this;
    }

    public function toUnitSystem(UnitSystem $unitSystem): Kilogram|Pound
    {
        if (UnitSystem::METRIC === $unitSystem) {
            return $this;
        }

        return $this->toPound();
    }
}
