<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection\UpdateActivityCollection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityReference;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\Collection\ProvideRaceDistanceFromPayload;
use App\Domain\Media\DropZone\ProvideMediaItemsFromDropZonePayload;
use App\Domain\Media\DropZone\RemovedMediaItem;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\DateRange;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class UpdateActivityCollection extends DomainCommand implements DeserializableCommand
{
    use ProvideMediaItemsFromDropZonePayload;
    use ProvidesCommandName;
    use ProvideRaceDistanceFromPayload;

    private function __construct(
        private ActivityCollectionId $activityCollectionId,
        private string $name,
        private ?string $description,
        private ActivityCollectionType $type,
        private Kilometer|Mile|null $raceDistance,
        private ?NewMediaItem $newMediaItem,
        private ?RemovedMediaItem $removedMediaItem,
        private bool $useRouteMapAsCover,
        private ActivityIds $activityIds,
        private ?ActivityId $activityIdToAdd,
        private ?DateRange $addActivitiesInRange,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $activityIds = $input->strings('activityIds');
        if (null === $activityIds && $input->has('activityIds')) {
            throw CouldNotDeserializeCommand::invalidPayload('The "activityIds" must be a list.');
        }

        try {
            $activityIds = ActivityIds::fromArray(array_map(
                ActivityId::fromString(...),
                $activityIds ?? [],
            ))->unique();
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "activityIds" contain an invalid activity id.');
        }

        $activityIdToAdd = $input->string('activityIdToAdd');
        $addActivitiesFrom = $input->string('addActivitiesFrom');
        $addActivitiesTill = $input->string('addActivitiesTill');
        $addsDateRange = null !== $addActivitiesFrom || null !== $addActivitiesTill;
        if (null !== $activityIdToAdd && $addsDateRange) {
            throw CouldNotDeserializeCommand::invalidPayload('Add one activity or a date range, not both.');
        }

        try {
            $activityIdToAdd = null === $activityIdToAdd ? null : ActivityReference::parse($activityIdToAdd);
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "activityIdToAdd" is an invalid activity id.');
        }

        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $addActivitiesFrom ?? '');
        $till = \DateTimeImmutable::createFromFormat('!Y-m-d', $addActivitiesTill ?? '');
        if ($addsDateRange && (!$from || $from->format('Y-m-d') !== $addActivitiesFrom || !$till || $till->format('Y-m-d') !== $addActivitiesTill)) {
            throw CouldNotDeserializeCommand::invalidPayload('Fill in both dates to add the activities in a date range.');
        }

        try {
            $addActivitiesInRange = $from && $till ? DateRange::fromDates(
                from: SerializableDateTime::fromDateTimeImmutable($from),
                till: SerializableDateTime::fromDateTimeImmutable($till),
            ) : null;
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The start date must be on or before the end date.');
        }

        [$newMediaItems, $removedMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'coverMediaItem',
        );

        $type = ActivityCollectionType::tryFrom($input->string('type') ?? '') ?? throw CouldNotDeserializeCommand::invalidPayload('The type is invalid.');

        return new self(
            activityCollectionId: ActivityCollectionId::fromString($input->string('activityCollectionId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "activityCollectionId" is required.')),
            name: $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.'),
            description: $input->string('description'),
            type: $type,
            raceDistance: self::parseRaceDistance(
                input: $input,
                type: $type,
            ),
            newMediaItem: $newMediaItems[0] ?? null,
            removedMediaItem: $removedMediaItems[0] ?? null,
            useRouteMapAsCover: $input->bool('useRouteMapAsCover') ?? false,
            activityIds: $activityIds,
            activityIdToAdd: $activityIdToAdd,
            addActivitiesInRange: $addActivitiesInRange,
        );
    }

    public function getActivityCollectionId(): ActivityCollectionId
    {
        return $this->activityCollectionId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getType(): ActivityCollectionType
    {
        return $this->type;
    }

    public function getRaceDistance(): Kilometer|Mile|null
    {
        return $this->raceDistance;
    }

    public function getNewMediaItem(): ?NewMediaItem
    {
        return $this->newMediaItem;
    }

    public function getRemovedMediaItem(): ?RemovedMediaItem
    {
        return $this->removedMediaItem;
    }

    public function useRouteMapAsCover(): bool
    {
        return $this->useRouteMapAsCover;
    }

    public function getActivityIds(): ActivityIds
    {
        return $this->activityIds;
    }

    public function getActivityIdToAdd(): ?ActivityId
    {
        return $this->activityIdToAdd;
    }

    public function getAddActivitiesInRange(): ?DateRange
    {
        return $this->addActivitiesInRange;
    }
}
