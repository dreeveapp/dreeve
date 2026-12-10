<?php

namespace App\Domain\Gear;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityTypes;
use App\Domain\Import\ImportMode;
use App\Domain\Integration\AI\SupportsAITooling;
use App\Domain\Media\MediaItem;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\Eventing\RecordsEvents;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Time\Hour;
use App\Infrastructure\Measurement\Time\Seconds;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Money\Money;

#[ORM\Entity]
#[ORM\Table(name: 'Gear')]
#[ORM\Index(name: 'Gear_type', columns: ['type'])]
final class Gear implements SupportsAITooling
{
    use ProvideTimeFormats;
    use RecordsEvents;

    private ?MediaItem $mediaItem = null;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private readonly GearId $gearId,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private readonly SerializableDateTime $createdOn,
        private readonly Meter $distanceInMeter,
        #[ORM\Column(type: Types::STRING)]
        private readonly string $name,
        #[ORM\Column(type: Types::BOOLEAN)]
        private readonly bool $isRetired,
        #[ORM\Column(type: Types::STRING, enumType: GearType::class, options: ['default' => GearType::IMPORTED->value])]
        private readonly GearType $type,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?MediaItemId $mediaItemId,
        private readonly Seconds $movingTime,
        private readonly Meter $elevation,
        private readonly int $numberOfActivities,
        private readonly int $totalCalories,
        private readonly ActivityTypes $activityTypes,
        private readonly ?ActivityType $mainActivityType,
        #[ORM\Embedded(class: Money::class)]
        private readonly ?Money $purchasePrice,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private readonly ?string $notes,
    ) {
    }

    public static function create(
        GearId $gearId,
        SerializableDateTime $createdOn,
        string $name,
        bool $isRetired,
        GearType $type,
        ?string $notes,
        ?MediaItemId $mediaItemId = null,
    ): self {
        $gear = new self(
            gearId: $gearId,
            createdOn: $createdOn,
            distanceInMeter: Meter::zero(),
            name: $name,
            isRetired: $isRetired,
            type: $type,
            mediaItemId: $mediaItemId,
            movingTime: Seconds::zero(),
            elevation: Meter::zero(),
            numberOfActivities: 0,
            totalCalories: 0,
            activityTypes: ActivityTypes::empty(),
            mainActivityType: null,
            purchasePrice: null,
            notes: $notes,
        );
        $gear->recordThat(new GearWasAdded());

        return $gear;
    }

    public static function fromState(
        GearId $gearId,
        Meter $distanceInMeter,
        SerializableDateTime $createdOn,
        string $name,
        bool $isRetired,
        GearType $type,
        ?MediaItemId $mediaItemId,
        Seconds $movingTime,
        Meter $elevation,
        int $numberOfActivities,
        int $totalCalories,
        ?Money $purchasePrice,
        ?string $notes,
    ): self {
        return new self(
            gearId: $gearId,
            createdOn: $createdOn,
            distanceInMeter: $distanceInMeter,
            name: $name,
            isRetired: $isRetired,
            type: $type,
            mediaItemId: $mediaItemId,
            movingTime: $movingTime,
            elevation: $elevation,
            numberOfActivities: $numberOfActivities,
            totalCalories: $totalCalories,
            activityTypes: ActivityTypes::empty(),
            mainActivityType: null,
            purchasePrice: $purchasePrice,
            notes: $notes,
        );
    }

    public function getId(): GearId
    {
        return $this->gearId;
    }

    public function getType(): GearType
    {
        return $this->type;
    }

    public function isDeletableIn(ImportMode $importMode): bool
    {
        return $this->type->isCustom() || $importMode->isFiles();
    }

    public function delete(): void
    {
        $this->recordThat(new GearWasDeleted());
    }

    public function withName(string $name): self
    {
        $clone = clone ($this, [
            'name' => $name,
        ]);
        if ($this->name !== $name) {
            $clone->recordThat(new GearWasUpdated());
        }

        return $clone;
    }

    public function getOriginalName(): string
    {
        return $this->name;
    }

    public function getName(): string
    {
        return sprintf('%s%s', $this->name, $this->isRetired() ? ' ☠️' : '');
    }

    public function getDistance(): Kilometer
    {
        return $this->distanceInMeter->toKilometer();
    }

    public function getMovingTime(): Seconds
    {
        return $this->movingTime;
    }

    public function getElevation(): Meter
    {
        return $this->elevation;
    }

    public function getNumberOfActivities(): int
    {
        return $this->numberOfActivities;
    }

    public function getTotalCalories(): int
    {
        return $this->totalCalories;
    }

    public function getMovingTimeFormatted(): string
    {
        return $this->formatDurationAsHumanString($this->movingTime->toInt());
    }

    public function getMovingTimeInHours(): Hour
    {
        return $this->movingTime->toHour();
    }

    public function getAverageDistance(): Kilometer
    {
        if (0 === $this->numberOfActivities) {
            return Kilometer::zero();
        }

        return Kilometer::from($this->getDistance()->toFloat() / $this->numberOfActivities);
    }

    public function getAverageSpeed(): KmPerHour
    {
        $movingTimeInSeconds = $this->movingTime->toFloat();
        if (0.0 === $movingTimeInSeconds) {
            return KmPerHour::zero();
        }

        return KmPerHour::from(($this->getDistance()->toFloat() / $movingTimeInSeconds) * 3600);
    }

    public function getRelativeCostPerHour(): ?Money
    {
        $movingTimeInHours = $this->getMovingTimeInHours()->toInt();

        return $this->getPurchasePrice()?->divide($movingTimeInHours > 0 ? $movingTimeInHours : 1);
    }

    public function getRelativeCostPerWorkout(): ?Money
    {
        return $this->getPurchasePrice()?->divide($this->numberOfActivities > 0 ? $this->numberOfActivities : 1);
    }

    public function getRelativeCostPerDistanceUnit(UnitSystem $unitSystem): ?Money
    {
        $distance = $this->getDistance()->toUnitSystem($unitSystem)->toInt();

        return $this->getPurchasePrice()?->divide($distance > 0 ? $distance : 1);
    }

    public function isRetired(): bool
    {
        return $this->isRetired;
    }

    public function withIsRetired(bool $isRetired): self
    {
        $clone = clone ($this, [
            'isRetired' => $isRetired,
        ]);
        if ($this->isRetired !== $isRetired) {
            $clone->recordThat(new GearWasUpdated());
        }

        return $clone;
    }

    public function getStatus(): GearStatus
    {
        return $this->isRetired() ? GearStatus::RETIRED : GearStatus::ACTIVE;
    }

    public function getCreatedOn(): SerializableDateTime
    {
        return $this->createdOn;
    }

    public function getMediaItemId(): ?MediaItemId
    {
        return $this->mediaItemId;
    }

    public function withMediaItemId(?MediaItemId $mediaItemId): self
    {
        $clone = clone ($this, [
            'mediaItemId' => $mediaItemId,
        ]);
        if ((string) $this->mediaItemId !== (string) $mediaItemId) {
            $clone->recordThat(new GearWasUpdated());
        }

        return $clone;
    }

    public function getMediaItem(): ?MediaItem
    {
        return $this->mediaItem;
    }

    public function withMediaItem(?MediaItem $mediaItem): self
    {
        return clone ($this, [
            'mediaItem' => $mediaItem,
        ]);
    }

    public function getActivityTypes(): ActivityTypes
    {
        return $this->activityTypes;
    }

    public function withActivityTypes(ActivityTypes $activityTypes): self
    {
        return clone ($this, [
            'activityTypes' => $activityTypes,
        ]);
    }

    public function getMainActivityType(): ?ActivityType
    {
        return $this->mainActivityType;
    }

    public function withMainActivityType(?ActivityType $mainActivityType): self
    {
        return clone ($this, [
            'mainActivityType' => $mainActivityType,
        ]);
    }

    public function getPurchasePrice(): ?Money
    {
        return $this->purchasePrice;
    }

    public function withPurchasePrice(Money $purchasePrice): self
    {
        $clone = clone ($this, [
            'purchasePrice' => $purchasePrice,
        ]);
        if (!$this->purchasePrice?->equals($purchasePrice)) {
            $clone->recordThat(new GearWasUpdated());
        }

        return $clone;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function withNotes(?string $notes): self
    {
        $clone = clone ($this, [
            'notes' => $notes,
        ]);
        if ($this->notes !== $notes) {
            $clone->recordThat(new GearWasUpdated());
        }

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function exportForAITooling(): array
    {
        return [
            'id' => $this->getId()->toUnprefixedString(),
            'totalDistanceInKilometer' => $this->getDistance(),
            'name' => $this->getName(),
            'isRetired' => $this->isRetired(),
        ];
    }
}
