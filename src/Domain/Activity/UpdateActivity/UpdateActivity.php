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
        if (!isset($payload['activityId'], $payload['name'])
            || !is_string($payload['activityId'])
            || !is_string($payload['name'])) {
            throw CouldNotDeserializeCommand::invalidPayload('An "activityId" and "name" are required.');
        }

        $name = trim($payload['name']);
        if ('' === $name) {
            throw CouldNotDeserializeCommand::invalidPayload('The name cannot be empty.');
        }

        if (!isset($payload['sportType']) || !is_string($payload['sportType']) || !$sportType = SportType::tryFrom($payload['sportType'])) {
            throw CouldNotDeserializeCommand::invalidPayload('A valid "sportType" is required.');
        }

        $workoutType = null;
        if (isset($payload['workoutType']) && is_string($payload['workoutType']) && '' !== trim($payload['workoutType'])
            && !$workoutType = WorkoutType::tryFrom(trim($payload['workoutType']))) {
            throw CouldNotDeserializeCommand::invalidPayload('The "workoutType" is invalid.');
        }

        $description = isset($payload['description']) && is_string($payload['description']) ? trim($payload['description']) : '';
        $deviceName = isset($payload['deviceName']) && is_string($payload['deviceName']) ? trim($payload['deviceName']) : '';

        $gearId = isset($payload['gearId']) && is_string($payload['gearId']) && '' !== trim($payload['gearId'])
            ? GearId::fromString(trim($payload['gearId']))
            : null;

        [$newMediaItems, $removedMediaItems] = self::parseMediaItems($payload, 'mediaItems');

        $excludedFrom = is_array($payload['excludedFrom'] ?? null) ? $payload['excludedFrom'] : [];
        $exclusions = array_values(array_filter(
            ActivityExclusion::cases(),
            static fn (ActivityExclusion $exclusion): bool => filter_var($excludedFrom[$exclusion->value] ?? false, FILTER_VALIDATE_BOOLEAN),
        ));

        return new self(
            activityId: ActivityId::fromString($payload['activityId']),
            name: ActivityName::fromString($name),
            sportType: $sportType,
            workoutType: $workoutType,
            description: '' !== $description ? $description : null,
            deviceName: '' !== $deviceName ? $deviceName : null,
            gearId: $gearId,
            calories: self::parseCalories(Input::from($payload)),
            isCommute: filter_var($payload['isCommute'] ?? false, FILTER_VALIDATE_BOOLEAN),
            isGroupActivity: filter_var($payload['isGroupActivity'] ?? false, FILTER_VALIDATE_BOOLEAN),
            excludedFrom: ActivityExclusions::fromArray($exclusions),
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
