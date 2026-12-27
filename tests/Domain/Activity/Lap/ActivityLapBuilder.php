<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Lap;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Lap\ActivityLap;
use App\Domain\Activity\Lap\ActivityLapId;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;

final class ActivityLapBuilder
{
    private ActivityLapId $lapId;
    private ActivityId $activityId;
    private int $lapNumber = 1;
    private readonly string $name = 'test';
    private readonly int $elapsedTimeInSeconds = 120;
    private readonly int $movingTimeInSeconds = 110;
    private readonly Meter $distance;
    private MetersPerSecond $averageSpeed;
    private readonly MetersPerSecond $minAverageSpeed;
    private readonly MetersPerSecond $maxAverageSpeed;
    private MetersPerSecond $maxSpeed;
    private readonly Meter $elevationDifference;
    private ?int $maxHeartRate = null;
    private ?int $averagePower = null;
    private ?int $maxPower = null;
    private ?int $averageCadence = null;
    private ?int $maxCadence = null;

    private function __construct()
    {
        $this->lapId = ActivityLapId::fromUnprefixed('test');
        $this->activityId = ActivityId::fromUnprefixed('test');
        $this->distance = Meter::from(100);
        $this->elevationDifference = Meter::from(2);
        $this->averageSpeed = MetersPerSecond::from(3);
        $this->minAverageSpeed = MetersPerSecond::from(1);
        $this->maxAverageSpeed = MetersPerSecond::from(8);
        $this->maxSpeed = MetersPerSecond::from(8);
    }

    public static function fromDefaults(): self
    {
        return new self();
    }

    public function build(): ActivityLap
    {
        return ActivityLap::fromState(
            lapId: $this->lapId,
            activityId: $this->activityId,
            lapNumber: $this->lapNumber,
            name: $this->name,
            elapsedTimeInSeconds: $this->elapsedTimeInSeconds,
            movingTimeInSeconds: $this->movingTimeInSeconds,
            distance: $this->distance,
            averageSpeed: $this->averageSpeed,
            minAverageSpeed: $this->minAverageSpeed,
            maxAverageSpeed: $this->maxAverageSpeed,
            maxSpeed: $this->maxSpeed,
            elevationDifference: $this->elevationDifference,
            averageHeartRate: null,
            maxHeartRate: $this->maxHeartRate,
            averagePower: $this->averagePower,
            maxPower: $this->maxPower,
            averageCadence: $this->averageCadence,
            maxCadence: $this->maxCadence,
        );
    }

    public function withLapId(ActivityLapId $lapId): self
    {
        $this->lapId = $lapId;

        return $this;
    }

    public function withActivityId(ActivityId $activityId): self
    {
        $this->activityId = $activityId;

        return $this;
    }

    public function withLapNumber(int $labNumber): self
    {
        $this->lapNumber = $labNumber;

        return $this;
    }

    public function withAverageSpeed(MetersPerSecond $averageSpeed): self
    {
        $this->averageSpeed = $averageSpeed;

        return $this;
    }

    public function withMaxSpeed(MetersPerSecond $maxSpeed): self
    {
        $this->maxSpeed = $maxSpeed;

        return $this;
    }

    public function withAveragePower(int $averagePower): self
    {
        $this->averagePower = $averagePower;

        return $this;
    }

    public function withMaxPower(int $maxPower): self
    {
        $this->maxPower = $maxPower;

        return $this;
    }

    public function withAverageCadence(int $averageCadence): self
    {
        $this->averageCadence = $averageCadence;

        return $this;
    }

    public function withMaxCadence(int $maxCadence): self
    {
        $this->maxCadence = $maxCadence;

        return $this;
    }

    public function withMaxHeartRate(int $maxHeartRate): self
    {
        $this->maxHeartRate = $maxHeartRate;

        return $this;
    }
}
