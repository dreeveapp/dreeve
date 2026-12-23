<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection\AddActivityCollection;

use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityReference;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\Collection\ProvideRaceDistanceFromPayload;
use App\Domain\Media\DropZone\ProvideMediaItemsFromDropZonePayload;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Serialization\Input;

final readonly class AddActivityCollection extends DomainCommand implements DeserializableCommand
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
        private bool $useRouteMapAsCover,
        private ActivityIds $activityIds,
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
                ActivityReference::parse(...),
                $activityIds ?? [],
            ));
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "activityIds" contain an invalid activity id.');
        }

        [$newMediaItems] = self::parseMediaItems(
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
            useRouteMapAsCover: $input->bool('useRouteMapAsCover') ?? false,
            activityIds: $activityIds,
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

    public function useRouteMapAsCover(): bool
    {
        return $this->useRouteMapAsCover;
    }

    public function getActivityIds(): ActivityIds
    {
        return $this->activityIds;
    }
}
