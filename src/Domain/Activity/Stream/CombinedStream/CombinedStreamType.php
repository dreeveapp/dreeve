<?php

declare(strict_types=1);

namespace App\Domain\Activity\Stream\CombinedStream;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\StreamType;
use App\Infrastructure\Measurement\UnitSystem;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum CombinedStreamType: string implements TranslatableInterface
{
    case ALTITUDE = 'altitude';
    case WATTS = 'watts';
    case CADENCE = 'cadence';
    case STEPS_PER_MINUTE = 'spm';
    case HEART_RATE = 'heartrate';
    case VELOCITY = 'velocity';
    case PACE = 'pace';
    case DISTANCE = 'distance';
    case LAT_LNG = 'latlng';
    case TIME = 'time';
    case GRADE = 'grade';
    case TEMP = 'temp';

    public function getStreamType(): StreamType
    {
        return match ($this) {
            self::PACE, self::VELOCITY => StreamType::VELOCITY,
            self::STEPS_PER_MINUTE => StreamType::CADENCE,
            self::GRADE => StreamType::GRADE,
            default => StreamType::from($this->value),
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::DISTANCE => $translator->trans('Distance'),
            self::ALTITUDE => $translator->trans('Elevation'),
            self::HEART_RATE => $translator->trans('Heart rate'),
            self::CADENCE,
            self::STEPS_PER_MINUTE => $translator->trans('Cadence'),
            self::WATTS => $translator->trans('Power'),
            self::PACE => $translator->trans('Pace'),
            self::VELOCITY => $translator->trans('Speed'),
            self::TEMP => $translator->trans('Temperature'),
            default => throw new \RuntimeException(sprintf('Cannot translate CombinedStreamType "%s"', $this->value)),
        };
    }

    public function getSuffix(UnitSystem $unitSystem, SportType $sportType): string
    {
        return match ($this) {
            self::HEART_RATE => 'bpm',
            self::CADENCE => 'rpm',
            self::STEPS_PER_MINUTE => 'spm',
            self::WATTS => 'watt',
            self::PACE => $unitSystem->paceSymbol(),
            self::ALTITUDE => $unitSystem->elevationSymbol(),
            self::VELOCITY => $sportType->getVelocityUnit()->speedSymbol($unitSystem),
            self::TEMP => $unitSystem->temperatureSymbol(),
            default => throw new \RuntimeException('Suffix not supported for '.$this->value),
        };
    }

    public function getSeriesColor(): string
    {
        return match ($this) {
            self::ALTITUDE => '#a6a6a6',
            self::HEART_RATE => '#ee6666',
            self::CADENCE,
            self::STEPS_PER_MINUTE => '#91cc75',
            self::WATTS => '#73c0de',
            self::PACE,
            self::VELOCITY => '#fac858',
            self::TEMP => '#fc8452',
            default => '#cccccc',
        };
    }

    public function isChartable(): bool
    {
        return match ($this) {
            self::DISTANCE, self::LAT_LNG, self::TIME, self::GRADE, self::TEMP => false,
            default => true,
        };
    }
}
