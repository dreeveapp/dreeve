<?php

declare(strict_types=1);

namespace App\Domain\Segment;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\LeafletMap;
use App\Domain\Activity\RealWorldMap;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Import\ImportMode;
use App\Domain\Integration\AI\SupportsAITooling;
use App\Domain\Segment\SegmentEffort\SegmentEffort;
use App\Domain\Zwift\CouldNotDetermineZwiftMap;
use App\Domain\Zwift\ZwiftMap;
use App\Infrastructure\Eventing\RecordsEvents;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Infrastructure\ValueObject\String\Name;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'Segment_detailsHaveBeenImported', columns: ['detailsHaveBeenImported'])]
#[ORM\Index(name: 'Segment_type', columns: ['type'])]
final class Segment implements SupportsAITooling
{
    use RecordsEvents;

    private ?SegmentEffort $bestEffort = null;
    private int $numberOfTimesRidden = 0;
    private ?SerializableDateTime $lastEffortDate = null;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private readonly SegmentId $segmentId,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly Name $name,
        #[ORM\Column(type: Types::STRING)]
        private readonly SportType $sportType,
        #[ORM\Column(type: Types::INTEGER)]
        private readonly Kilometer $distance,
        #[ORM\Column(type: Types::FLOAT)]
        private readonly float $maxGradient,
        #[ORM\Column(type: Types::BOOLEAN)]
        private readonly bool $isFavourite,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $climbCategory,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?string $deviceName,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?string $countryCode,
        #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
        private readonly bool $detailsHaveBeenImported,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private readonly ?EncodedPolyline $polyline,
        #[ORM\Embedded(class: Coordinate::class)]
        private readonly ?Coordinate $startingCoordinate,
        #[ORM\Column(type: Types::FLOAT, nullable: true)]
        private readonly ?float $averageGradient,
        #[ORM\Column(type: Types::STRING, enumType: SegmentType::class, options: ['default' => SegmentType::IMPORTED->value])]
        private readonly SegmentType $type,
    ) {
    }

    public static function create(
        SegmentId $segmentId,
        Name $name,
        SportType $sportType,
        Kilometer $distance,
        float $maxGradient,
        bool $isFavourite,
        ?int $climbCategory,
        ?string $deviceName,
        ?string $countryCode,
        ?float $averageGradient,
        SegmentType $type,
    ): self {
        $segment = new self(
            segmentId: $segmentId,
            name: $name,
            sportType: $sportType,
            distance: $distance,
            maxGradient: $maxGradient,
            isFavourite: $isFavourite,
            climbCategory: $climbCategory,
            deviceName: $deviceName,
            countryCode: $countryCode,
            detailsHaveBeenImported: false,
            polyline: null,
            startingCoordinate: null,
            averageGradient: $averageGradient,
            type: $type,
        );
        $segment->recordThat(new SegmentWasAdded());

        return $segment;
    }

    public static function createCustom(
        SegmentId $segmentId,
        Name $name,
        SportType $sportType,
        Kilometer $distance,
        float $maxGradient,
        ?float $averageGradient,
        bool $isFavourite,
        ?string $countryCode,
        EncodedPolyline $polyline,
    ): self {
        $segment = new self(
            segmentId: $segmentId,
            name: $name,
            sportType: $sportType,
            distance: $distance,
            maxGradient: $maxGradient,
            isFavourite: $isFavourite,
            climbCategory: null,
            deviceName: null,
            countryCode: $countryCode,
            detailsHaveBeenImported: true,
            polyline: $polyline,
            startingCoordinate: $polyline->getStartingCoordinate(),
            averageGradient: $averageGradient,
            type: SegmentType::CUSTOM,
        );
        $segment->recordThat(new SegmentWasAdded());

        return $segment;
    }

    public static function fromState(
        SegmentId $segmentId,
        Name $name,
        SportType $sportType,
        Kilometer $distance,
        float $maxGradient,
        bool $isFavourite,
        ?int $climbCategory,
        ?string $deviceName,
        ?string $countryCode,
        bool $detailsHaveBeenImported,
        ?EncodedPolyline $polyline,
        ?Coordinate $startingCoordinate,
        ?float $averageGradient,
        SegmentType $type,
    ): self {
        return new self(
            segmentId: $segmentId,
            name: $name,
            sportType: $sportType,
            distance: $distance,
            maxGradient: $maxGradient,
            isFavourite: $isFavourite,
            climbCategory: $climbCategory,
            deviceName: $deviceName,
            countryCode: $countryCode,
            detailsHaveBeenImported: $detailsHaveBeenImported,
            polyline: $polyline,
            startingCoordinate: $startingCoordinate,
            averageGradient: $averageGradient,
            type: $type,
        );
    }

    public function getId(): SegmentId
    {
        return $this->segmentId;
    }

    public function getName(): Name
    {
        return $this->name;
    }

    public function getType(): SegmentType
    {
        return $this->type;
    }

    public function getDeviceName(): ?string
    {
        return $this->deviceName;
    }

    public function getDistance(): Kilometer
    {
        return $this->distance;
    }

    public function getMaxGradient(): float
    {
        return $this->maxGradient;
    }

    public function getAverageGradient(): ?float
    {
        return $this->averageGradient;
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    public function getMatchingSportTypes(): SportTypes
    {
        $activityType = $this->sportType->getActivityType();

        return match ($activityType) {
            ActivityType::RIDE, ActivityType::RUN, ActivityType::WALK => $activityType->getSportTypes(),
            default => SportTypes::fromArray([$this->sportType]),
        };
    }

    public function isZwiftSegment(): bool
    {
        return 'zwift' === strtolower($this->getDeviceName() ?? '');
    }

    public function isRouvySegment(): bool
    {
        return 'rouvy' === strtolower($this->getDeviceName() ?? '');
    }

    public function isMyWhooshSegment(): bool
    {
        return 'mywhoosh' === strtolower($this->getDeviceName() ?? '');
    }

    public function getBestEffort(): ?SegmentEffort
    {
        return $this->bestEffort;
    }

    public function withBestEffort(?SegmentEffort $segmentEffort): self
    {
        return clone ($this, [
            'bestEffort' => $segmentEffort,
        ]);
    }

    public function getNumberOfTimesRidden(): int
    {
        return $this->numberOfTimesRidden;
    }

    public function withNumberOfTimesRidden(int $numberOfTimesRidden): self
    {
        return clone ($this, [
            'numberOfTimesRidden' => $numberOfTimesRidden,
        ]);
    }

    public function getLastEffortDate(): ?SerializableDateTime
    {
        return $this->lastEffortDate;
    }

    public function withLastEffortDate(?SerializableDateTime $lastEffortDate): self
    {
        return clone ($this, [
            'lastEffortDate' => $lastEffortDate,
        ]);
    }

    public function isFavourite(): bool
    {
        return $this->isFavourite;
    }

    public function withIsFavourite(bool $isFavourite): self
    {
        if ($isFavourite === $this->isFavourite) {
            return $this;
        }

        $segment = clone ($this, [
            'isFavourite' => $isFavourite,
        ]);
        $segment->recordOnlyOnce(new SegmentWasUpdated($this->segmentId));

        return $segment;
    }

    public function withName(Name $name): self
    {
        if ((string) $name === (string) $this->name) {
            return $this;
        }

        $segment = clone ($this, [
            'name' => $name,
        ]);
        $segment->recordOnlyOnce(new SegmentWasUpdated($this->segmentId));

        return $segment;
    }

    public function isDeletableIn(ImportMode $importMode): bool
    {
        return $this->type->isCustom() || $importMode->isFiles();
    }

    public function delete(): void
    {
        $this->recordThat(new SegmentWasDeleted($this->segmentId));
    }

    public function detailsHaveBeenImported(): bool
    {
        return $this->detailsHaveBeenImported;
    }

    public function flagDetailsAsImported(): self
    {
        return clone ($this, [
            'detailsHaveBeenImported' => true,
        ]);
    }

    public function getPolyline(): ?EncodedPolyline
    {
        return $this->polyline;
    }

    public function withPolyline(?EncodedPolyline $polyline): self
    {
        return clone ($this, [
            'polyline' => $polyline,
        ]);
    }

    public function getStartingCoordinate(): ?Coordinate
    {
        return $this->startingCoordinate;
    }

    public function getCountryCode(): ?string
    {
        return $this->countryCode;
    }

    public function getStravaUrl(): ?string
    {
        if ($this->type->isCustom()) {
            return null;
        }

        return 'https://www.strava.com/segments/'.$this->getId()->toUnprefixedString();
    }

    public function getWindAheadUrl(): ?string
    {
        if (!($polyline = $this->getPolyline()) instanceof EncodedPolyline) {
            return null;
        }
        if ($this->isZwiftSegment() || $this->isRouvySegment() || $this->isMyWhooshSegment()) {
            return null;
        }

        return 'https://windahead.app/#'.http_build_query(
            data: [
                'polyline' => (string) $polyline,
                'name' => (string) $this->getName(),
            ],
            arg_separator: '&',
            encoding_type: PHP_QUERY_RFC3986,
        );
    }

    public function getLeafletMap(): ?LeafletMap
    {
        if (!$this->getPolyline() instanceof EncodedPolyline) {
            return null;
        }
        if (!$this->isZwiftSegment()) {
            return new RealWorldMap();
        }
        if (!($startingCoordinate = $this->getStartingCoordinate()) instanceof Coordinate) {
            return null;
        }

        try {
            return ZwiftMap::forStartingCoordinate($startingCoordinate);
        } catch (CouldNotDetermineZwiftMap) {
            // Very old Zwift activities have routes that we don't have corresponding maps for.
        }

        return null;
    }

    /**
     * @return string[]
     */
    public function getSearchables(): array
    {
        return array_filter([
            (string) $this->getName(),
        ]);
    }

    /**
     * @return array<string, int|string>
     */
    public function getFilterables(UnitSystem $unitSystem): array
    {
        return array_filter([
            'isKom' => $this->isKOM() ? 'isKom' : '',
            'isFavourite' => $this->isFavourite() ? 'isFavourite' : '',
            'sportType' => $this->getSportType()->value,
            'countryCode' => $this->getCountryCode() ?? '',
            'distance' => (int) round($this->getDistance()->toUnitSystem($unitSystem)->toFloat() * 10), // We don't want to filter on float values, but integers instead.
            'averageGradient' => $this->getAverageGradient() ? (int) round($this->getAverageGradient() * 10) : null, // We don't want to filter on float values, but integers instead.
            'maxGradient' => (int) round($this->getMaxGradient() * 10), // We don't want to filter on float values, but integers instead.
            'lastEffortDate' => $this->getLastEffortDate() instanceof SerializableDateTime ? $this->getLastEffortDate()->getTimestamp() * 1000 : null, // JS timestamp is in milliseconds,
        ]);
    }

    /**
     * @return array<string, string|int|float>
     */
    public function getSortables(): array
    {
        return array_filter([
            'name' => (string) $this->getName(),
            'distance' => (int) ($this->getDistance()->toFloat() * 1000),
            'average-gradient' => (int) ($this->getAverageGradient() * 100),
            'ride-count' => $this->getNumberOfTimesRidden(),
            'last-effort-date' => $this->getLastEffortDate()?->getTimestamp(),
        ]);
    }

    public function getClimbCategory(): ?int
    {
        return $this->climbCategory;
    }

    /**
     * @return array<string, mixed>
     */
    public function exportForAITooling(): array
    {
        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'sportType' => $this->getSportType()->value,
            'distanceInKilometer' => $this->getDistance(),
            'isFavourite' => $this->isFavourite(),
            'climbCategory' => $this->getClimbCategory(),
            'stravaUrl' => $this->getStravaUrl(),
        ];
    }

    public function isKOM(): bool
    {
        $komSegmentIds = [
            12128917,
            22813206,
            17267489,
            24700976,
            24701010,
            33620168,
            38170246,
            12744502,
            28433453,
            16784833,
            16784850,
            16802545,
            12109030,
            12128029,
            18397965,
            18389384,
            37039571,
            38138480,
            38132913,
            26935782,
            38147800,
            16781407,
            16781411,
            12128826,
            26935782,
            37049451,
            24682578,
            19141090,
            19141092,
            24690967,
            14120182,
            30407861,
            32762879,
            33636401,
            33636430,
            28432293,
            28432259,
            38170244,
            33636632,
            37033150,
            21343975,
            21343961,
            14270131,
            21747822,
            21747891,
            18389384,
            21705871,
            19975123,
            19975123,
            19610530,
            19976280,
            19631579,
            1269095,
            19974951,
            20023906,
            19631565,
        ];

        if ($this->type->isImported() && in_array((int) $this->getId()->toUnprefixedString(), $komSegmentIds, true)) {
            return true;
        }

        return $this->getClimbCategory() > 0;
    }
}
