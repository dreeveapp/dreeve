<?php

declare(strict_types=1);

namespace App\Domain\Activity\Shifting;

use App\Domain\Activity\ActivityId;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ActivityDrivetrainUsage')]
#[ORM\Index(name: 'ActivityDrivetrainUsage_positionTeeth', columns: ['position', 'teeth'])]
final readonly class ActivityDrivetrainUsage
{
    use ProvideTimeFormats;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING)]
        private ActivityId $activityId,
        #[ORM\Id, ORM\Column(type: Types::STRING)]
        private DrivetrainPosition $position,
        #[ORM\Id, ORM\Column(type: Types::INTEGER)]
        private int $gearNumber,
        #[ORM\Column(type: Types::INTEGER)]
        private int $teeth,
        #[ORM\Column(type: Types::INTEGER)]
        private int $timeInSeconds,
        #[ORM\Column(type: Types::INTEGER)]
        private int $shiftCount,
    ) {
    }

    public static function create(
        ActivityId $activityId,
        DrivetrainPosition $position,
        int $gearNumber,
        int $teeth,
        int $timeInSeconds,
        int $shiftCount,
    ): self {
        return new self(
            activityId: $activityId,
            position: $position,
            gearNumber: $gearNumber,
            teeth: $teeth,
            timeInSeconds: $timeInSeconds,
            shiftCount: $shiftCount,
        );
    }

    public static function fromState(
        ActivityId $activityId,
        DrivetrainPosition $position,
        int $gearNumber,
        int $teeth,
        int $timeInSeconds,
        int $shiftCount,
    ): self {
        return new self(
            activityId: $activityId,
            position: $position,
            gearNumber: $gearNumber,
            teeth: $teeth,
            timeInSeconds: $timeInSeconds,
            shiftCount: $shiftCount,
        );
    }

    public function getActivityId(): ActivityId
    {
        return $this->activityId;
    }

    public function getPosition(): DrivetrainPosition
    {
        return $this->position;
    }

    public function getGearNumber(): int
    {
        return $this->gearNumber;
    }

    public function getTeeth(): int
    {
        return $this->teeth;
    }

    public function getTimeInSeconds(): int
    {
        return $this->timeInSeconds;
    }

    public function getFormattedTime(): string
    {
        return $this->formatDurationAsPaddedClock($this->timeInSeconds);
    }

    public function getShiftCount(): int
    {
        return $this->shiftCount;
    }
}
