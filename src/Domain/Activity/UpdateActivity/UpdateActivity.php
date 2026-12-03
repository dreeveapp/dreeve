<?php

declare(strict_types=1);

namespace App\Domain\Activity\UpdateActivity;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ProvideCaloriesFromPayload;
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

final readonly class UpdateActivity extends DomainCommand implements DeserializableCommand
{
    use ProvideCaloriesFromPayload;
    use ProvideMediaItemsFromDropZonePayload;
    use ProvidesCommandName;

    /**
     * @param array<NewMediaItem>     $newMediaItems
     * @param array<RemovedMediaItem> $removedMediaItems
     */
    private function __construct(
        private ActivityId $activityId,
        private ActivityName $name,
        private SportType $sportType,
        private ?WorkoutType $workoutType,
        private ?string $description,
        private ?string $deviceName,
        private ?GearId $gearId,
        private ?int $calories,
        private bool $isCommute,
        private bool $isGroupActivity,
        private ActivityExclusions $excludedFrom,
        private array $newMediaItems,
        private array $removedMediaItems,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);
        $workoutType = $input->string('workoutType');
        $gearId = $input->string('gearId');
        $excludedFrom = $input->input('excludedFrom');
        [$newMediaItems, $removedMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'mediaItems',
        );

        return new self(
            activityId: ActivityId::fromString($input->string('activityId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "activityId" is required.')),
            name: ActivityName::fromString($input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.')),
            sportType: SportType::tryFrom($input->string('sportType') ?? '') ?? throw CouldNotDeserializeCommand::invalidPayload('A valid "sportType" is required.'),
            workoutType: null !== $workoutType ? WorkoutType::tryFrom($workoutType) ?? throw CouldNotDeserializeCommand::invalidPayload('The "workoutType" is invalid.') : null,
            description: $input->string('description'),
            deviceName: $input->string('deviceName'),
            gearId: null !== $gearId ? GearId::fromString($gearId) : null,
            calories: self::parseCalories($input),
            isCommute: $input->bool('isCommute') ?? false,
            isGroupActivity: $input->bool('isGroupActivity') ?? false,
            excludedFrom: ActivityExclusions::fromArray(array_values(array_filter(
                ActivityExclusion::cases(),
                static fn (ActivityExclusion $exclusion): bool => $excludedFrom?->bool($exclusion->value) ?? false,
            ))),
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

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    public function getWorkoutType(): ?WorkoutType
    {
        return $this->workoutType;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDeviceName(): ?string
    {
        return $this->deviceName;
    }

    public function getGearId(): ?GearId
    {
        return $this->gearId;
    }

    public function getCalories(): ?int
    {
        return $this->calories;
    }

    public function isCommute(): bool
    {
        return $this->isCommute;
    }

    public function isGroupActivity(): bool
    {
        return $this->isGroupActivity;
    }

    public function getExcludedFrom(): ActivityExclusions
    {
        return $this->excludedFrom;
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
