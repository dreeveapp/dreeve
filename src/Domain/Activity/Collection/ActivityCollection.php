<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Media\MediaItem;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\Eventing\RecordsEvents;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ActivityCollection')]
final class ActivityCollection
{
    use RecordsEvents;

    private ?MediaItem $coverMediaItem = null;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private readonly ActivityCollectionId $activityCollectionId,
        #[ORM\Column(type: Types::STRING)]
        private readonly string $name,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private readonly ?string $description,
        #[ORM\Column(type: Types::STRING, enumType: ActivityCollectionType::class)]
        private readonly ActivityCollectionType $type,
        #[ORM\Column(type: Types::FLOAT, nullable: true)]
        private readonly ?float $raceDistance,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?string $raceDistanceUnit,
        #[ORM\Column(type: Types::JSON)]
        private readonly ActivityIds $activityIds,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?MediaItemId $coverMediaItemId,
        #[ORM\Column(type: Types::BOOLEAN)]
        private readonly bool $useRouteMapAsCover,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private readonly SerializableDateTime $createdOn,
    ) {
    }

    public static function create(
        ActivityCollectionId $activityCollectionId,
        string $name,
        ?string $description,
        ActivityCollectionType $type,
        Kilometer|Mile|null $raceDistance,
        ActivityIds $activityIds,
        ?MediaItemId $coverMediaItemId,
        bool $useRouteMapAsCover,
        SerializableDateTime $createdOn,
    ): self {
        $activityCollection = new self(
            activityCollectionId: $activityCollectionId,
            name: $name,
            description: $description,
            type: $type,
            raceDistance: $raceDistance?->toFloat(),
            raceDistanceUnit: $raceDistance?->getSymbol(),
            activityIds: $activityIds,
            coverMediaItemId: $coverMediaItemId,
            useRouteMapAsCover: $useRouteMapAsCover,
            createdOn: $createdOn,
        );
        $activityCollection->recordThat(new ActivityCollectionWasAdded());

        return $activityCollection;
    }

    public static function fromState(
        ActivityCollectionId $activityCollectionId,
        string $name,
        ?string $description,
        ActivityCollectionType $type,
        Kilometer|Mile|null $raceDistance,
        ActivityIds $activityIds,
        ?MediaItemId $coverMediaItemId,
        bool $useRouteMapAsCover,
        SerializableDateTime $createdOn,
    ): self {
        return new self(
            activityCollectionId: $activityCollectionId,
            name: $name,
            description: $description,
            type: $type,
            raceDistance: $raceDistance?->toFloat(),
            raceDistanceUnit: $raceDistance?->getSymbol(),
            activityIds: $activityIds,
            coverMediaItemId: $coverMediaItemId,
            useRouteMapAsCover: $useRouteMapAsCover,
            createdOn: $createdOn,
        );
    }

    public function getId(): ActivityCollectionId
    {
        return $this->activityCollectionId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function withName(string $name): self
    {
        if ($name === $this->name) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'name' => $name,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function withDescription(?string $description): self
    {
        if ($description === $this->description) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'description' => $description,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getType(): ActivityCollectionType
    {
        return $this->type;
    }

    public function withType(ActivityCollectionType $type): self
    {
        if ($type === $this->type) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'type' => $type,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getRaceDistance(): Kilometer|Mile|null
    {
        if (null === $this->raceDistance) {
            return null;
        }

        return 'mi' === $this->raceDistanceUnit ? Mile::from($this->raceDistance) : Kilometer::from($this->raceDistance);
    }

    public function withRaceDistance(Kilometer|Mile|null $raceDistance): self
    {
        if ($raceDistance?->toFloat() === $this->raceDistance && $raceDistance?->getSymbol() === $this->raceDistanceUnit) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'raceDistance' => $raceDistance?->toFloat(),
            'raceDistanceUnit' => $raceDistance?->getSymbol(),
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getAverageSpeedFor(Activity $activity): KmPerHour
    {
        $raceDistance = $this->getRaceDistance();
        $elapsedTimeInSeconds = $activity->getElapsedTimeInSeconds();
        if (null === $raceDistance || 0 === $elapsedTimeInSeconds) {
            return $activity->getAverageSpeed();
        }

        return KmPerHour::from($raceDistance->toUnitSystem(UnitSystem::METRIC)->toFloat() / $elapsedTimeInSeconds * 3600);
    }

    public function getActivityIds(): ActivityIds
    {
        return $this->activityIds;
    }

    public function withActivityIds(ActivityIds $activityIds): self
    {
        if (count($activityIds) === count($this->activityIds)
            && !array_any($activityIds->toArray(), fn (ActivityId $activityId): bool => !$this->activityIds->has($activityId))) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'activityIds' => $activityIds,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getCoverMediaItemId(): ?MediaItemId
    {
        return $this->coverMediaItemId;
    }

    public function withCoverMediaItemId(?MediaItemId $coverMediaItemId): self
    {
        if ((string) $coverMediaItemId === (string) $this->coverMediaItemId) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'coverMediaItemId' => $coverMediaItemId,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function getCoverMediaItem(): ?MediaItem
    {
        return $this->coverMediaItem;
    }

    public function withCoverMediaItem(?MediaItem $coverMediaItem): self
    {
        return clone ($this, [
            'coverMediaItem' => $coverMediaItem,
        ]);
    }

    public function useRouteMapAsCover(): bool
    {
        return $this->useRouteMapAsCover;
    }

    public function withUseRouteMapAsCover(bool $useRouteMapAsCover): self
    {
        if ($useRouteMapAsCover === $this->useRouteMapAsCover) {
            return $this;
        }

        $activityCollection = clone ($this, [
            'useRouteMapAsCover' => $useRouteMapAsCover,
        ]);
        $activityCollection->recordOnlyOnce(new ActivityCollectionWasUpdated($this->activityCollectionId));

        return $activityCollection;
    }

    public function delete(): void
    {
        $this->recordThat(new ActivityCollectionWasDeleted($this->activityCollectionId));
    }

    public function getCreatedOn(): SerializableDateTime
    {
        return $this->createdOn;
    }
}
