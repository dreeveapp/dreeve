<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Length;

use App\Infrastructure\Measurement\ConvertableToUnitSystem;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class Foot implements ConvertableToUnitSystem
{
    use ProvideMeasurementUnit;

    public const float FACTOR_TO_METER = 0.3048;

    public function getSymbol(): string
    {
        return 'ft';
    }

    public function toMeter(): Meter
    {
        return Meter::from($this->value * self::FACTOR_TO_METER);
    }

    public function toUnitSystem(UnitSystem $unitSystem): Foot|Meter
    {
        if (UnitSystem::IMPERIAL === $unitSystem) {
            return $this;
        }

        return $this->toMeter();
    }
}
