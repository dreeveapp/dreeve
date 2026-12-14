<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\SportType\SportType;
use App\Infrastructure\Measurement\Length\ConvertableToMeter;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use App\Infrastructure\Measurement\Velocity\Velocity;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'ActivityBestEffort_sportTypeIndex', columns: ['sportType'])]
final readonly class ActivityBestEffort
{
    use ProvideTimeFormats;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING)]
        private ActivityId $activityId,
        #[ORM\Id, ORM\Column(type: Types::INTEGER)]
        private Meter $distanceInMeter,
        #[ORM\Column(type: Types::STRING)]
        private SportType $sportType,
        #[ORM\Column(type: Types::INTEGER)]
        private int $timeInSeconds,
        private SerializableDateTime $startDateTime,
    ) {
    }

    public static function create(
        ActivityId $activityId,
        Meter $distanceInMeter,
        SportType $sportType,
        int $timeInSeconds,
        SerializableDateTime $startDateTime,
    ): self {
        return new self(
            activityId: $activityId,
            distanceInMeter: $distanceInMeter,
            sportType: $sportType,
            timeInSeconds: $timeInSeconds,
            startDateTime: $startDateTime,
        );
    }

    public static function fromState(
        ActivityId $activityId,
        Meter $distanceInMeter,
        SportType $sportType,
        int $timeInSeconds,
        SerializableDateTime $startDateTime,
    ): self {
        return new self(
            activityId: $activityId,
            distanceInMeter: $distanceInMeter,
            sportType: $sportType,
            timeInSeconds: $timeInSeconds,
            startDateTime: $startDateTime,
        );
    }

    public function getActivityId(): ActivityId
    {
        return $this->activityId;
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    public function getDistanceInMeter(): Meter
    {
        return $this->distanceInMeter;
    }

    public function getTimeInSeconds(): int
    {
        return $this->timeInSeconds;
    }

    public function getStartDateTime(): SerializableDateTime
    {
        return $this->startDateTime;
    }

    public function getFormattedTime(): string
    {
        return $this->formatDurationAsPaddedClock($this->getTimeInSeconds());
    }

    public function getAverageVelocity(): Velocity
    {
        $velocity = MetersPerSecond::from($this->getDistanceInMeter()->toFloat() / $this->getTimeInSeconds());
        if ($this->getSportType()->getVelocityDisplayPreference() instanceof SecPerKm) {
            return $velocity->toSecPerKm();
        }

        return $this->getSportType()->getVelocityUnit()->toSpeed($velocity->toKmPerHour());
    }

    public function getBestEffortDistance(): ?ConvertableToMeter
    {
        $bestEffortDistances = $this->getSportType()->getActivityType()->getDistancesForBestEffortCalculation();
        foreach ($bestEffortDistances as $bestEffortDistance) {
            if ($this->getDistanceInMeter()->toInt() !== $bestEffortDistance->toMeter()->toInt()) {
                continue;
            }

            return $bestEffortDistance;
        }

        return null; // @codeCoverageIgnore
    }
}
