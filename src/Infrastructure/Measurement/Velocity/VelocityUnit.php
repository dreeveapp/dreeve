<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement\Velocity;

use App\Infrastructure\Measurement\UnitSystem;

enum VelocityUnit
{
    case KM_PER_HOUR;
    case KNOT;
    case SEC_PER_KM;
    case SEC_PER_100_METER;

    public function isPace(): bool
    {
        return match ($this) {
            self::SEC_PER_KM, self::SEC_PER_100_METER => true,
            self::KM_PER_HOUR, self::KNOT => false,
        };
    }

    public function convert(KmPerHour $speed): KmPerHour|Knot|SecPerKm|SecPer100Meter
    {
        return match ($this) {
            self::SEC_PER_KM => $speed->toMetersPerSecond()->toSecPerKm(),
            self::SEC_PER_100_METER => $speed->toMetersPerSecond()->toSecPerKm()->toSecPer100Meter(),
            self::KM_PER_HOUR, self::KNOT => $this->toSpeed($speed),
        };
    }

    public function toSpeed(KmPerHour $speed): KmPerHour|Knot
    {
        if (self::KNOT === $this) {
            return $speed->toKnots();
        }

        return $speed;
    }

    public function symbol(UnitSystem $unitSystem): string
    {
        return match ($this) {
            self::SEC_PER_KM => $unitSystem->paceSymbol(),
            self::SEC_PER_100_METER => '/100m',
            self::KM_PER_HOUR, self::KNOT => $this->speedSymbol($unitSystem),
        };
    }

    public function speedSymbol(UnitSystem $unitSystem): string
    {
        return $this->toSpeed(KmPerHour::zero())->toUnitSystem($unitSystem)->getSymbol();
    }
}
