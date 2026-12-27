<?php

declare(strict_types=1);

namespace App\Domain\Activity\Lap;

use App\Domain\Activity\ActivityId;
use App\Domain\Integration\AI\SupportsAITooling;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\Measurement\Velocity\SecPer100Meter;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'ActivitySplit_activityId', columns: ['activityId'])]
final readonly class ActivityLap implements SupportsAITooling
{
    use ProvideTimeFormats;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private ActivityLapId $lapId,
        #[ORM\Column(type: Types::STRING)]
        private ActivityId $activityId,
        #[ORM\Column(type: Types::INTEGER)]
        private int $lapNumber,
        #[ORM\Column(type: Types::STRING)]
        private string $name,
        #[ORM\Column(type: Types::INTEGER)]
        private int $elapsedTimeInSeconds,
        #[ORM\Column(type: Types::INTEGER)]
        private int $movingTimeInSeconds,
        #[ORM\Column(type: Types::INTEGER)]
        private Meter $distance,
        #[ORM\Column(type: Types::FLOAT)]
        private MetersPerSecond $averageSpeed,
        #[ORM\Column(type: Types::FLOAT)]
        private MetersPerSecond $minAverageSpeed,
        #[ORM\Column(type: Types::FLOAT)]
        private MetersPerSecond $maxAverageSpeed,
        #[ORM\Column(type: Types::FLOAT)]
        private MetersPerSecond $maxSpeed,
        #[ORM\Column(type: Types::INTEGER)]
        private Meter $elevationDifference,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $averageHeartRate,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $maxHeartRate,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $averagePower,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $maxPower,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $averageCadence,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private ?int $maxCadence,
    ) {
    }

    public static function create(
        ActivityLapId $lapId,
        ActivityId $activityId,
        int $lapNumber,
        string $name,
        int $elapsedTimeInSeconds,
        int $movingTimeInSeconds,
        Meter $distance,
        MetersPerSecond $averageSpeed,
        MetersPerSecond $minAverageSpeed,
        MetersPerSecond $maxAverageSpeed,
        MetersPerSecond $maxSpeed,
        Meter $elevationDifference,
        ?int $averageHeartRate,
        ?int $maxHeartRate,
        ?int $averagePower,
        ?int $maxPower,
        ?int $averageCadence,
        ?int $maxCadence,
    ): self {
        return new self(
            lapId: $lapId,
            activityId: $activityId,
            lapNumber: $lapNumber,
            name: $name,
            elapsedTimeInSeconds: $elapsedTimeInSeconds,
            movingTimeInSeconds: $movingTimeInSeconds,
            distance: $distance,
            averageSpeed: $averageSpeed,
            minAverageSpeed: $minAverageSpeed,
            maxAverageSpeed: $maxAverageSpeed,
            maxSpeed: $maxSpeed,
            elevationDifference: $elevationDifference,
            averageHeartRate: $averageHeartRate,
            maxHeartRate: $maxHeartRate,
            averagePower: $averagePower,
            maxPower: $maxPower,
            averageCadence: $averageCadence,
            maxCadence: $maxCadence,
        );
    }

    public static function fromState(
        ActivityLapId $lapId,
        ActivityId $activityId,
        int $lapNumber,
        string $name,
        int $elapsedTimeInSeconds,
        int $movingTimeInSeconds,
        Meter $distance,
        MetersPerSecond $averageSpeed,
        MetersPerSecond $minAverageSpeed,
        MetersPerSecond $maxAverageSpeed,
        MetersPerSecond $maxSpeed,
        Meter $elevationDifference,
        ?int $averageHeartRate,
        ?int $maxHeartRate,
        ?int $averagePower,
        ?int $maxPower,
        ?int $averageCadence,
        ?int $maxCadence,
    ): self {
        return new self(
            lapId: $lapId,
            activityId: $activityId,
            lapNumber: $lapNumber,
            name: $name,
            elapsedTimeInSeconds: $elapsedTimeInSeconds,
            movingTimeInSeconds: $movingTimeInSeconds,
            distance: $distance,
            averageSpeed: $averageSpeed,
            minAverageSpeed: $minAverageSpeed,
            maxAverageSpeed: $maxAverageSpeed,
            maxSpeed: $maxSpeed,
            elevationDifference: $elevationDifference,
            averageHeartRate: $averageHeartRate,
            maxHeartRate: $maxHeartRate,
            averagePower: $averagePower,
            maxPower: $maxPower,
            averageCadence: $averageCadence,
            maxCadence: $maxCadence,
        );
    }

    public function withActivityId(ActivityId $activityId): self
    {
        return clone ($this, [
            'activityId' => $activityId,
        ]);
    }

    public function getLapId(): ActivityLapId
    {
        return $this->lapId;
    }

    public function getActivityId(): ActivityId
    {
        return $this->activityId;
    }

    public function getLapNumber(): int
    {
        return $this->lapNumber;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getElapsedTimeInSeconds(): int
    {
        return $this->elapsedTimeInSeconds;
    }

    public function getMovingTimeInSeconds(): int
    {
        return $this->movingTimeInSeconds;
    }

    public function getMovingTimeFormatted(): string
    {
        return $this->formatDurationAsClock($this->getMovingTimeInSeconds());
    }

    public function getDistance(): Meter
    {
        return $this->distance;
    }

    public function getDistanceInKilometer(): Kilometer
    {
        return $this->getDistance()->toKilometer();
    }

    public function getPaceInSecPerKm(): SecPerKm
    {
        return $this->getAverageSpeed()->toSecPerKm();
    }

    public function getPaceInSecPer100Meter(): SecPer100Meter
    {
        return $this->getAverageSpeed()->toSecPerKm()->toSecPer100Meter();
    }

    public function getAverageSpeed(): MetersPerSecond
    {
        return $this->averageSpeed;
    }

    public function getRelativePacePercentage(): float
    {
        $minAverageSpeed = $this->getMinAverageSpeed()->toFloat();
        $maxAverageSpeed = $this->getMaxAverageSpeed()->toFloat();

        if ($maxAverageSpeed <= 0.0) {
            return 0.0;
        }

        if ($maxAverageSpeed === $minAverageSpeed) {
            return 0.0;
        }

        $min = $minAverageSpeed * 0.85;
        $max = $maxAverageSpeed * 1.05;
        $averageSpeed = $this->getAverageSpeed()->toFloat();

        $relative = ($averageSpeed - $min) / ($max - $min) * 100;
        $relative = clamp($relative, 0, 100);

        return round($relative, 2);
    }

    public function getMinAverageSpeed(): MetersPerSecond
    {
        return $this->minAverageSpeed;
    }

    public function getMaxAverageSpeed(): MetersPerSecond
    {
        return $this->maxAverageSpeed;
    }

    public function getMaxSpeed(): MetersPerSecond
    {
        return $this->maxSpeed;
    }

    public function getElevationDifference(): Meter
    {
        return $this->elevationDifference;
    }

    public function getAverageHeartRate(): ?int
    {
        return $this->averageHeartRate;
    }

    public function getMaxHeartRate(): ?int
    {
        return $this->maxHeartRate;
    }

    public function getAveragePower(): ?int
    {
        return $this->averagePower;
    }

    public function getMaxPower(): ?int
    {
        return $this->maxPower;
    }

    public function getAverageCadence(): ?int
    {
        return $this->averageCadence;
    }

    public function getMaxCadence(): ?int
    {
        return $this->maxCadence;
    }

    /**
     * @return array<string, mixed>
     */
    public function exportForAITooling(): array
    {
        return [
            'id' => $this->getLapId()->toUnprefixedString(),
            'lapNumber' => $this->getLapNumber(),
            'elapsedTimeInSeconds' => $this->getElapsedTimeInSeconds(),
            'movingTimeInSeconds' => $this->getMovingTimeInSeconds(),
            'distanceInMeter' => $this->getDistance(),
            'averageSpeedInMetersPerSecond' => $this->getAverageSpeed(),
            'maxSpeedInMetersPerSecond' => $this->getMaxSpeed(),
            'elevationDifferenceInMeter' => $this->getElevationDifference(),
            'averageHeartRate' => $this->getAverageHeartRate(),
            'averagePowerInWatts' => $this->getAveragePower(),
            'maxPowerInWatts' => $this->getMaxPower(),
            'averageCadence' => $this->getAverageCadence(),
            'maxCadence' => $this->getMaxCadence(),
            'maxHeartRate' => $this->getMaxHeartRate(),
        ];
    }
}
