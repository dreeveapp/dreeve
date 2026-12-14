<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Length;

use App\Infrastructure\Measurement\ConvertableToUnitSystem;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class Meter implements ConvertableToMeter, ConvertableToUnitSystem
{
    use ProvideMeasurementUnit;

    public function getSymbol(): string
    {
        return 'm';
    }

    public function toFoot(): Foot
    {
        return Foot::from($this->value / Foot::FACTOR_TO_METER);
    }

    public function toKilometer(): Kilometer
    {
        return Kilometer::from($this->value / 1000);
    }

    public function toUnitSystem(UnitSystem $unitSystem): Meter|Foot
    {
        if (UnitSystem::METRIC === $unitSystem) {
            return $this;
        }

        return $this->toFoot();
    }

    public function toMeter(): Meter
    {
        return $this;
    }
}
