<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Velocity;

use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Measurement\ProvideMeasurementUnit;
use App\Infrastructure\Measurement\UnitSystem;

final readonly class MilesPerHour implements Velocity
{
    use ProvideMeasurementUnit;

    public function getSymbol(): string
    {
        return 'mph';
    }

    public function toKmH(): KmPerHour
    {
        return KmPerHour::from($this->value * Mile::FACTOR_TO_KM);
    }

    public function toUnitSystem(UnitSystem $unitSystem): MilesPerHour|KmPerHour
    {
        if (UnitSystem::IMPERIAL === $unitSystem) {
            return $this;
        }

        return $this->toKmH();
    }
}
