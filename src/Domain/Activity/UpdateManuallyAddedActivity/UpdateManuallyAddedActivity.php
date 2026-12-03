<?php

declare(strict_types=1);

namespace App\Domain\Activity\UpdateManuallyAddedActivity;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ProvideActivityPayload;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Domain\Gear\GearId;
use App\Domain\Media\DropZone\ProvideMediaItemsFromDropZonePayload;
use App\Domain\Media\DropZone\RemovedMediaItem;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class UpdateManuallyAddedActivity extends DomainCommand implements DeserializableCommand
{
    use ProvideMediaItemsFromDropZonePayload;
    use ProvideActivityPayload;
    use ProvidesCommandName;

    /**
     * @param array<NewMediaItem>     $newMediaItems
     * @param array<RemovedMediaItem> $removedMediaItems
     */
    private function __construct(
        private ActivityId $activityId,
        private ActivityName $name,
        private ?string $description,
        private SportType $sportType,
        private ?WorkoutType $workoutType,
        private SerializableDateTime $startDateTime,
        private int $durationInSeconds,
        private float $distance,
        private float $elevation,
        private ?GearId $gearId,
        private ?int $calories,
        private ?int $averageHeartRate,
        private ?int $maxHeartRate,
        private bool $isCommute,
        private bool $isGroupActivity,
        private array $newMediaItems,
        private array $removedMediaItems,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $activityId = $input->string('activityId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "activityId" is required.');
        $gearId = $input->string('gearId');
        $workoutType = $input->string('workoutType');
        [$newMediaItems, $removedMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'mediaItems',
        );
        [$averageHeartRate, $maxHeartRate] = self::parseHeartRates($input);

        return new self(
            activityId: ActivityId::fromString($activityId),
            name: ActivityName::fromString($input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.')),
            description: $input->string('description'),
            sportType: SportType::tryFrom($input->string('sportType') ?? '') ?? throw CouldNotDeserializeCommand::invalidPayload('A valid "sportType" is required.'),
            workoutType: null === $workoutType ? null : (WorkoutType::tryFrom($workoutType) ?? throw CouldNotDeserializeCommand::invalidPayload('The "workoutType" is invalid.')),
            startDateTime: self::parseStartDateTime($input),
            durationInSeconds: self::parseDurationInSeconds($input),
            distance: self::parsePositiveNumber(
                input: $input,
                key: 'distance',
            ),
            elevation: self::parsePositiveNumber(
                input: $input,
                key: 'elevation',
            ),
            gearId: null !== $gearId ? GearId::fromString($gearId) : null,
            calories: self::parseCalories($input),
            averageHeartRate: $averageHeartRate,
            maxHeartRate: $maxHeartRate,
            isCommute: $input->bool('isCommute') ?? false,
            isGroupActivity: $input->bool('isGroupActivity') ?? false,
            newMediaItems: $newMediaItems,
            removedMediaItems: $removedMediaItems,
        );
    }

    public function getActivityId(): ActivityId
    {
        return $this->activityId;
    }

    public function getName(): ActivityName
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    public function getWorkoutType(): ?WorkoutType
    {
        return $this->workoutType;
    }

    public function getStartDateTime(): SerializableDateTime
    {
        return $this->startDateTime;
    }

    public function getDurationInSeconds(): int
    {
        return $this->durationInSeconds;
    }

    public function getDistance(): float
    {
        return $this->distance;
    }

    public function getElevation(): float
    {
        return $this->elevation;
    }

    public function getGearId(): ?GearId
    {
        return $this->gearId;
    }

    public function getCalories(): ?int
    {
        return $this->calories;
    }

    public function getAverageHeartRate(): ?int
    {
        return $this->averageHeartRate;
    }

    public function getMaxHeartRate(): ?int
    {
        return $this->maxHeartRate;
    }

    public function isCommute(): bool
    {
        return $this->isCommute;
    }

    public function isGroupActivity(): bool
    {
        return $this->isGroupActivity;
    }

    /**
     * @return array<NewMediaItem>
     */
    public function getNewMediaItems(): array
    {
        return $this->newMediaItems;
    }

    /**
     * @return array<RemovedMediaItem>
     */
    public function getRemovedMediaItems(): array
    {
        return $this->removedMediaItems;
    }
}
