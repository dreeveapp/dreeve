<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Length;

use App\Infrastructure\Measurement\ConvertableToUnitSystem;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class Mile implements ConvertableToMeter, ConvertableToUnitSystem
{
    use ProvideMeasurementUnit;

    public const float FACTOR_TO_KM = 1.609344;

    public function getSymbol(): string
    {
        return 'mi';
    }

    public function toKilometer(): Kilometer
    {
        return Kilometer::from($this->value * self::FACTOR_TO_KM);
    }

    public function toMeter(): Meter
    {
        return $this->toKilometer()->toMeter();
    }

    public function toUnitSystem(UnitSystem $unitSystem): Mile|Kilometer
    {
        if (UnitSystem::IMPERIAL === $unitSystem) {
            return $this;
        }

        return $this->toKilometer();
    }
}
