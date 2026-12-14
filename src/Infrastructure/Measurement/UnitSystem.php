<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement;

use App\Infrastructure\Measurement\Length\Foot;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Measurement\Mass\Kilogram;
use App\Infrastructure\Measurement\Mass\Pound;
use App\Infrastructure\Measurement\Temperature\Celsius;
use App\Infrastructure\Measurement\Temperature\Fahrenheit;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Measurement\Velocity\MilesPerHour;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum UnitSystem: string implements TranslatableInterface
{
    case METRIC = 'metric';
    case IMPERIAL = 'imperial';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::METRIC => $translator->trans('Metric', locale: $locale),
            self::IMPERIAL => $translator->trans('Imperial', locale: $locale),
        };
    }

    public function distance(float $value): Kilometer|Mile
    {
        if (UnitSystem::METRIC === $this) {
            return Kilometer::from($value);
        }

        return Mile::from($value);
    }

    public function distanceSymbol(): string
    {
        return $this->distance(1)->getSymbol();
    }

    public function elevation(float $value): Meter|Foot
    {
        if (UnitSystem::METRIC === $this) {
            return Meter::from($value);
        }

        return Foot::from($value);
    }

    public function elevationSymbol(): string
    {
        return $this->elevation(1)->getSymbol();
    }

    public function proximity(float $value): Meter|Foot
    {
        if (UnitSystem::METRIC === $this) {
            return Meter::from($value);
        }

        return Foot::from($value);
    }

    public function proximitySymbol(): string
    {
        return $this->proximity(1)->getSymbol();
    }

    public function speed(float $value): KmPerHour|MilesPerHour
    {
        if (UnitSystem::METRIC === $this) {
            return KmPerHour::from($value);
        }

        return MilesPerHour::from($value);
    }

    public function weight(float $value): Kilogram|Pound
    {
        if (UnitSystem::METRIC === $this) {
            return Kilogram::from($value);
        }

        return Pound::from($value);
    }

    public function weightSymbol(): string
    {
        return $this->weight(1)->getSymbol();
    }

    public function temperature(float $value): Celsius|Fahrenheit
    {
        if (UnitSystem::METRIC === $this) {
            return Celsius::from($value);
        }

        return Fahrenheit::from($value);
    }

    public function temperatureSymbol(): string
    {
        return $this->temperature(1)->getSymbol();
    }

    public function paceSymbol(): string
    {
        return SecPerKm::zero()->toUnitSystem($this)->getSymbol();
    }

    public function getSvgIcon(): string
    {
        return match ($this) {
            self::METRIC => 'ruler',
            self::IMPERIAL => 'vader',
        };
    }

    /**
     * @return UnitSystem[]
     */
    public function casesWithPreferredFirst(): array
    {
        return [$this, ...array_filter(self::cases(), fn (self $case): bool => $case !== $this)];
    }
}
