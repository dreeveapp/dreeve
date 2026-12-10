<?php

declare(strict_types=1);

namespace App\Domain\Athlete\HeartRateZone;

final readonly class TimeInHeartRateZones
{
    private int $totalTimeInSeconds;

    private function __construct(
        private int $timeInZoneOne,
        private int $timeInZoneTwo,
        private int $timeInZoneThree,
        private int $timeInZoneFour,
        private int $timeInZoneFive,
    ) {
        $this->totalTimeInSeconds = $this->timeInZoneOne + $this->timeInZoneTwo
            + $this->timeInZoneThree + $this->timeInZoneFour + $this->timeInZoneFive;
    }

    public static function create(
        int $timeInZoneOne,
        int $timeInZoneTwo,
        int $timeInZoneThree,
        int $timeInZoneFour,
        int $timeInZoneFive,
    ): self {
        return new self(
            timeInZoneOne: $timeInZoneOne,
            timeInZoneTwo: $timeInZoneTwo,
            timeInZoneThree: $timeInZoneThree,
            timeInZoneFour: $timeInZoneFour,
            timeInZoneFive: $timeInZoneFive,
        );
    }

    public function getTimeInZoneOne(): int
    {
        return $this->timeInZoneOne;
    }

    public function getPercentageInZoneOne(): float
    {
        return round($this->calculatePercentage($this->timeInZoneOne), 1);
    }

    public function getTimeInZoneTwo(): int
    {
        return $this->timeInZoneTwo;
    }

    public function getPercentageInZoneTwo(): float
    {
        return round($this->calculatePercentage($this->timeInZoneTwo), 1);
    }

    public function getTimeInZoneThree(): int
    {
        return $this->timeInZoneThree;
    }

    public function getPercentageInZoneThree(): float
    {
        return round($this->calculatePercentage($this->timeInZoneThree), 1);
    }

    public function getTimeInZoneFour(): int
    {
        return $this->timeInZoneFour;
    }

    public function getPercentageInZoneFour(): float
    {
        return round($this->calculatePercentage($this->timeInZoneFour), 1);
    }

    public function getTimeInZoneFive(): int
    {
        return $this->timeInZoneFive;
    }

    public function getPercentageInZoneFive(): float
    {
        return round($this->calculatePercentage($this->timeInZoneFive), 1);
    }

    public function getTotalTimeInSeconds(): int
    {
        return $this->totalTimeInSeconds;
    }

    public function getPercentageInLowZones(): float
    {
        return $this->calculatePercentage($this->timeInZoneOne + $this->timeInZoneTwo);
    }

    public function getPercentageInMediumZone(): float
    {
        return $this->calculatePercentage($this->timeInZoneThree);
    }

    public function getPercentageInHighZones(): float
    {
        return $this->calculatePercentage($this->timeInZoneFour + $this->timeInZoneFive);
    }

    private function calculatePercentage(int $number): float
    {
        if (0 === $this->totalTimeInSeconds) {
            return 0;
        }

        return $number / $this->totalTimeInSeconds * 100;
    }
}
