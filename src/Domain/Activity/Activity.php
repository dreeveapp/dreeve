<?php

namespace App\Domain\Activity;

use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Gear\GearId;
use App\Domain\Gear\RecordingDevice\RecordingDeviceId;
use App\Domain\Gear\Sensor\ConnectedSensors;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Domain\Media\MediaItem;
use App\Domain\Media\MediaItemIds;
use App\Domain\Zwift\CouldNotDetermineZwiftMap;
use App\Domain\Zwift\ZwiftMap;
use App\Infrastructure\Eventing\RecordsEvents;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Length\NauticalMile;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Measurement\Velocity\Knot;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\Measurement\Velocity\SecPer100Meter;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use App\Infrastructure\Serialization\Escape;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\String\ExternalReferenceId;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Infrastructure\ValueObject\Time\SerializableTimezone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'Activity_startDateTimeIndex', columns: ['startDateTime'])]
#[ORM\Index(name: 'Activity_sportType', columns: ['sportType'])]
#[ORM\Index(name: 'Activity_gearId', columns: ['gearId'])]
#[ORM\Index(name: 'Activity_gearIdStartDateTime', columns: ['gearId', 'startDateTime'])]
#[ORM\Index(name: 'Activity_markedForDeletion', columns: ['markedForDeletion'])]
#[ORM\Index(name: 'Activity_importSource', columns: ['importSource'])]
final class Activity
{
    use RecordsEvents;
    use ProvideTimeFormats;

    public const string DATE_TIME_FORMAT = 'Y-m-d\TH:i:s\Z';

    #[ORM\Column(type: Types::STRING, nullable: true)]
    // @phpstan-ignore-next-line
    private ActivityType $activityType;
    #[ORM\Column(type: Types::JSON, nullable: true)]
    // @phpstan-ignore-next-line
    private readonly array $data;
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    // @phpstan-ignore-next-line
    private readonly bool $markedForDeletion;

    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private readonly ActivityId $activityId,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private readonly SerializableDateTime $startDateTime,
        #[ORM\Column(type: Types::STRING)]
        private readonly SportType $sportType,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly WorldType $worldType,
        #[ORM\Column(type: Types::STRING, options: ['default' => ImportSource::STRAVA_API->value])]
        private readonly ImportSource $importSource,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?ExternalReferenceId $externalReferenceId,
        #[ORM\Column(type: Types::STRING)]
        private readonly ActivityName $name,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?string $description,
        #[ORM\Column(type: Types::INTEGER)]
        private readonly Kilometer $distance,
        #[ORM\Column(type: Types::INTEGER)]
        private readonly Meter $elevation,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?Meter $descent,
        #[ORM\Embedded(class: Coordinate::class)]
        private readonly ?Coordinate $startingCoordinate,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $calories,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $kilojoules,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $averagePower,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $maxPower,
        #[ORM\Column(type: Types::FLOAT)]
        private readonly KmPerHour $averageSpeed,
        #[ORM\Column(type: Types::FLOAT)]
        private readonly KmPerHour $maxSpeed,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $averageHeartRate,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $maxHeartRate,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $averageCadence,
        #[ORM\Column(type: Types::INTEGER)]
        private readonly int $movingTimeInSeconds,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly int $elapsedTimeInSeconds,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?string $deviceName,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private readonly ?ConnectedSensors $connectedSensors,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private readonly MediaItemIds $mediaItemIds,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private readonly ?string $polyline,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private readonly RouteGeography $routeGeography,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private readonly ?string $weather,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?GearId $gearId,
        #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
        private readonly bool $isCommute,
        #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
        private readonly bool $isGroupActivity,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private readonly ?WorkoutType $workoutType,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?WorkoutRpe $workoutRpe,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        private readonly ?int $workoutFeel,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private readonly ActivityExclusions $excludedFrom,
    ) {
    }

    /**
     * @param array<mixed> $rawData
     */
    public static function createFromRawStravaData(array $rawData): self
    {
        $startDate = SerializableDateTime::createFromFormat(
            format: Activity::DATE_TIME_FORMAT,
            datetime: $rawData['start_date_local'],
            timezone: SerializableTimezone::default(),
        );

        $deviceName = $rawData['device_name'] ?? null;

        return self::create(
            activityId: ActivityId::fromUnprefixed((string) $rawData['id']),
            startDateTime: $startDate,
            sportType: SportType::from($rawData['sport_type']),
            worldType: WorldType::fromDeviceAndActivityName($deviceName, $rawData['name'] ?? ''),
            importSource: ImportSource::STRAVA_API,
            externalReferenceId: ExternalReferenceId::fromOptionalString($rawData['external_id'] ?? ''),
            name: ActivityName::fromString($rawData['name']),
            description: $rawData['description'],
            distance: Kilometer::from(round($rawData['distance'] / 1000, 3)),
            elevation: Meter::from(round($rawData['total_elevation_gain'])),
            descent: null,
            startingCoordinate: Coordinate::createFromOptionalLatAndLng(
                Latitude::fromOptionalString((string) ($rawData['start_latlng'][0] ?? '')),
                Longitude::fromOptionalString((string) ($rawData['start_latlng'][1] ?? '')),
            ),
            calories: (int) ($rawData['calories'] ?? 0),
            kilojoules: isset($rawData['kilojoules']) ? (int) $rawData['kilojoules'] : null,
            averagePower: isset($rawData['average_watts']) ? (int) $rawData['average_watts'] : null,
            maxPower: isset($rawData['max_watts']) ? (int) $rawData['max_watts'] : null,
            averageSpeed: MetersPerSecond::from($rawData['average_speed'])->toKmPerHour(),
            maxSpeed: MetersPerSecond::from($rawData['max_speed'])->toKmPerHour(),
            averageHeartRate: isset($rawData['average_heartrate']) ? (int) round($rawData['average_heartrate']) : null,
            maxHeartRate: isset($rawData['max_heartrate']) ? (int) round($rawData['max_heartrate']) : null,
            averageCadence: isset($rawData['average_cadence']) ? (int) round($rawData['average_cadence']) : null,
            movingTimeInSeconds: $rawData['moving_time'] ?? 0,
            elapsedTimeInSeconds: $rawData['elapsed_time'] ?? 0,
            deviceName: $deviceName,
            connectedSensors: null,
            mediaItemIds: MediaItemIds::empty(),
            polyline: $rawData['map']['summary_polyline'] ?? null,
            routeGeography: RouteGeography::create([]),
            weather: null,
            gearId: GearId::fromOptionalUnprefixed($rawData['gear_id'] ?? null),
            isCommute: $rawData['commute'] ?? false,
            isGroupActivity: ($rawData['athlete_count'] ?? 1) > 1,
            workoutType: WorkoutType::fromStravaInt($rawData['workout_type'] ?? null),
            workoutRpe: null,
            workoutFeel: null,
        );
    }

    public static function create(
        ActivityId $activityId,
        SerializableDateTime $startDateTime,
        SportType $sportType,
        WorldType $worldType,
        ImportSource $importSource,
        ?ExternalReferenceId $externalReferenceId,
        ActivityName $name,
        ?string $description,
        Kilometer $distance,
        Meter $elevation,
        ?Meter $descent,
        ?Coordinate $startingCoordinate,
        ?int $calories,
        ?int $kilojoules,
        ?int $averagePower,
        ?int $maxPower,
        KmPerHour $averageSpeed,
        KmPerHour $maxSpeed,
        ?int $averageHeartRate,
        ?int $maxHeartRate,
        ?int $averageCadence,
        int $movingTimeInSeconds,
        int $elapsedTimeInSeconds,
        ?string $deviceName,
        ?ConnectedSensors $connectedSensors,
        MediaItemIds $mediaItemIds,
        ?string $polyline,
        RouteGeography $routeGeography,
        ?string $weather,
        ?GearId $gearId,
        bool $isCommute,
        bool $isGroupActivity,
        ?WorkoutType $workoutType,
        ?WorkoutRpe $workoutRpe,
        ?int $workoutFeel,
    ): self {
        $activity = self::fromState(
            activityId: $activityId,
            startDateTime: $startDateTime,
            sportType: $sportType,
            worldType: $worldType,
            importSource: $importSource,
            externalReferenceId: $externalReferenceId,
            name: $name,
            description: $description,
            distance: $distance,
            elevation: $elevation,
            descent: $descent,
            startingCoordinate: $startingCoordinate,
            calories: $calories,
            kilojoules: $kilojoules,
            averagePower: $averagePower,
            maxPower: $maxPower,
            averageSpeed: $averageSpeed,
            maxSpeed: $maxSpeed,
            averageHeartRate: $averageHeartRate,
            maxHeartRate: $maxHeartRate,
            averageCadence: $averageCadence,
            movingTimeInSeconds: $movingTimeInSeconds,
            elapsedTimeInSeconds: $elapsedTimeInSeconds,
            deviceName: $deviceName,
            connectedSensors: $connectedSensors,
            mediaItemIds: $mediaItemIds,
            polyline: $polyline,
            routeGeography: $routeGeography,
            weather: $weather,
            gearId: $gearId,
            isCommute: $isCommute,
            isGroupActivity: $isGroupActivity,
            workoutType: $workoutType,
            workoutRpe: $workoutRpe,
            workoutFeel: $workoutFeel,
            excludedFrom: ActivityExclusions::empty(),
        );
        $activity->recordThat(new ActivityWasAdded($activity->getStartDate()));
        if ($activity->hasMappableRoute()) {
            $activity->recordThat(new ActivityRouteWasUpdated());
        }

        return $activity;
    }

    public static function fromState(
        ActivityId $activityId,
        SerializableDateTime $startDateTime,
        SportType $sportType,
        WorldType $worldType,
        ImportSource $importSource,
        ?ExternalReferenceId $externalReferenceId,
        ActivityName $name,
        ?string $description,
        Kilometer $distance,
        Meter $elevation,
        ?Meter $descent,
        ?Coordinate $startingCoordinate,
        ?int $calories,
        ?int $kilojoules,
        ?int $averagePower,
        ?int $maxPower,
        KmPerHour $averageSpeed,
        KmPerHour $maxSpeed,
        ?int $averageHeartRate,
        ?int $maxHeartRate,
        ?int $averageCadence,
        int $movingTimeInSeconds,
        int $elapsedTimeInSeconds,
        ?string $deviceName,
        ?ConnectedSensors $connectedSensors,
        MediaItemIds $mediaItemIds,
        ?string $polyline,
        RouteGeography $routeGeography,
        ?string $weather,
        ?GearId $gearId,
        bool $isCommute,
        bool $isGroupActivity,
        ?WorkoutType $workoutType,
        ?WorkoutRpe $workoutRpe,
        ?int $workoutFeel,
        ActivityExclusions $excludedFrom,
    ): self {
        return new self(
            activityId: $activityId,
            startDateTime: $startDateTime,
            sportType: $sportType,
            worldType: $worldType,
            importSource: $importSource,
            externalReferenceId: $externalReferenceId,
            name: $name,
            description: $description,
            distance: $distance,
            elevation: $elevation,
            descent: $descent,
            startingCoordinate: $startingCoordinate,
            calories: $calories,
            kilojoules: $kilojoules,
            averagePower: $averagePower,
            maxPower: $maxPower,
            averageSpeed: $averageSpeed,
            maxSpeed: $maxSpeed,
            averageHeartRate: $averageHeartRate,
            maxHeartRate: $maxHeartRate,
            averageCadence: $averageCadence,
            movingTimeInSeconds: $movingTimeInSeconds,
            elapsedTimeInSeconds: $elapsedTimeInSeconds,
            deviceName: $deviceName,
            connectedSensors: $connectedSensors,
            mediaItemIds: $mediaItemIds,
            polyline: $polyline,
            routeGeography: $routeGeography,
            weather: $weather,
            gearId: $gearId,
            isCommute: $isCommute,
            isGroupActivity: $isGroupActivity,
            workoutType: $workoutType,
            workoutRpe: $workoutRpe,
            workoutFeel: $workoutFeel,
            excludedFrom: $excludedFrom,
        );
    }

    public function delete(): void
    {
        $this->recordThat(new ActivityWasDeleted(
            activityId: $this->getId(),
            startDate: $this->getStartDate(),
        ));
    }

    public function getId(): ActivityId
    {
        return $this->activityId;
    }

    public function getStartDate(): SerializableDateTime
    {
        return $this->startDateTime;
    }

    public function withStartDateTime(SerializableDateTime $startDateTime): self
    {
        return $this->recordUpdate(clone ($this, [
            'startDateTime' => $startDateTime,
        ]));
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
    }

    public function getWorldType(): WorldType
    {
        return $this->worldType;
    }

    public function withWorldType(WorldType $worldType): self
    {
        return $this->recordUpdate(clone ($this, [
            'worldType' => $worldType,
        ]));
    }

    public function getImportSource(): ImportSource
    {
        return $this->importSource;
    }

    public function getExternalReferenceId(): ?ExternalReferenceId
    {
        return $this->externalReferenceId;
    }

    public function withSportType(SportType $sportType): self
    {
        return $this->recordUpdate(clone ($this, [
            'sportType' => $sportType,
        ]));
    }

    public function getStartingCoordinate(): ?Coordinate
    {
        return $this->startingCoordinate;
    }

    public function withStartingCoordinate(?Coordinate $coordinate): self
    {
        return $this->recordUpdate(clone ($this, [
            'startingCoordinate' => $coordinate,
        ]));
    }

    public function getGearId(): ?GearId
    {
        return $this->gearId;
    }

    public function getGearIdIncludingNone(): GearId
    {
        return $this->getGearId() ?? GearId::none();
    }

    public function withGear(
        ?GearId $gearId = null,
    ): self {
        return $this->recordUpdate(clone ($this, [
            'gearId' => $gearId,
        ]));
    }

    public function withoutGear(): self
    {
        return $this->recordUpdate(clone ($this, [
            'gearId' => null,
        ]));
    }

    public function getWeather(): ?Weather
    {
        if (!$this->weather) {
            return null;
        }
        if ($decodedWeather = Json::decode($this->weather)) {
            return Weather::fromState($decodedWeather);
        }

        return null;
    }

    public function withWeather(?Weather $weather): self
    {
        return $this->recordUpdate(clone ($this, [
            'weather' => Json::encode($weather),
        ]));
    }

    public function getMediaItemIds(): MediaItemIds
    {
        return $this->mediaItemIds;
    }

    public function withMediaItemIds(MediaItemIds $mediaItemIds): self
    {
        $clone = clone ($this, [
            'mediaItemIds' => $mediaItemIds,
        ]);

        if (Json::encode($this->getMediaItemIds()) !== Json::encode($clone->getMediaItemIds())) {
            $clone->recordThat(new ActivityImagesHaveBeenUpdated($clone->getId(), $clone->getStartDate()));
        }

        return $clone;
    }

    public function getOriginalName(): string
    {
        return (string) $this->name;
    }

    public function getName(): string
    {
        return ActivityName::forDisplay($this->getOriginalName());
    }

    public function getSanitizedName(): string
    {
        return Escape::forJsonEncode($this->getName());
    }

    public function withName(ActivityName $name): self
    {
        return $this->recordUpdate(clone ($this, [
            'name' => $name,
        ]));
    }

    public function getDescription(): string
    {
        return trim($this->description ?? '');
    }

    public function withDescription(?string $description): self
    {
        return $this->recordUpdate(clone ($this, [
            'description' => $description,
        ]));
    }

    public function getDistance(): Kilometer
    {
        return $this->distance;
    }

    public function withDistance(Kilometer $distance): self
    {
        return $this->recordUpdate(clone ($this, [
            'distance' => $distance,
        ]));
    }

    public function getDistanceInDisplayUnit(): NauticalMile|Kilometer
    {
        return $this->getSportType()->toDisplayDistance($this->getDistance());
    }

    public function getElevation(): Meter
    {
        return $this->elevation;
    }

    public function withElevation(Meter $elevation): self
    {
        return $this->recordUpdate(clone ($this, [
            'elevation' => $elevation,
        ]));
    }

    public function getDescent(): ?Meter
    {
        return $this->descent;
    }

    public function withDescent(?Meter $descent): self
    {
        return $this->recordUpdate(clone ($this, [
            'descent' => $descent,
        ]));
    }

    public function getCalories(): ?int
    {
        return $this->calories;
    }

    public function withCalories(?int $calories): self
    {
        return $this->recordUpdate(clone ($this, [
            'calories' => $calories,
        ]));
    }

    public function getKilojoules(): ?int
    {
        return $this->kilojoules;
    }

    public function withKilojoules(?int $kilojoules): self
    {
        return $this->recordUpdate(clone ($this, [
            'kilojoules' => $kilojoules,
        ]));
    }

    public function getAveragePower(): ?int
    {
        return $this->averagePower;
    }

    public function getMaxPower(): ?int
    {
        return $this->maxPower;
    }

    public function getAverageSpeed(): KmPerHour
    {
        return $this->averageSpeed;
    }

    public function withAverageSpeed(KmPerHour $averageSpeed): self
    {
        return $this->recordUpdate(clone ($this, [
            'averageSpeed' => $averageSpeed,
        ]));
    }

    public function getAverageSpeedInDisplayUnit(): Knot|KmPerHour
    {
        return $this->getSportType()->getVelocityUnit()->toSpeed($this->getAverageSpeed());
    }

    public function getPaceInSecPerKm(): SecPerKm
    {
        return $this->getAverageSpeed()->toMetersPerSecond()->toSecPerKm();
    }

    public function getPaceInSecPer100Meter(): SecPer100Meter
    {
        return $this->getAverageSpeed()->toMetersPerSecond()->toSecPerKm()->toSecPer100Meter();
    }

    public function getMaxSpeed(): KmPerHour
    {
        return $this->maxSpeed;
    }

    public function withMaxSpeed(KmPerHour $maxSpeed): self
    {
        return $this->recordUpdate(clone ($this, [
            'maxSpeed' => $maxSpeed,
        ]));
    }

    public function getMaxSpeedInDisplayUnit(): Knot|KmPerHour
    {
        return $this->getSportType()->getVelocityUnit()->toSpeed($this->getMaxSpeed());
    }

    public function getAverageHeartRate(): ?int
    {
        return $this->averageHeartRate;
    }

    public function withAverageHeartRate(?int $averageHeartRate): self
    {
        return $this->recordUpdate(clone ($this, [
            'averageHeartRate' => $averageHeartRate,
        ]));
    }

    public function getMaxHeartRate(): ?int
    {
        return $this->maxHeartRate;
    }

    public function withMaxHeartRate(?int $maxHeartRate): self
    {
        return $this->recordUpdate(clone ($this, [
            'maxHeartRate' => $maxHeartRate,
        ]));
    }

    public function getAverageCadence(): ?int
    {
        return $this->averageCadence;
    }

    public function getMovingTimeInSeconds(): int
    {
        return $this->movingTimeInSeconds;
    }

    public function getMovingTimeInHours(): float
    {
        return round($this->movingTimeInSeconds / 3600, 1);
    }

    public function withMovingTimeInSeconds(int $movingTimeInSeconds): self
    {
        return $this->recordUpdate(clone ($this, [
            'movingTimeInSeconds' => $movingTimeInSeconds,
        ]));
    }

    public function getMovingTimeFormatted(): string
    {
        return $this->formatDurationAsClock($this->getMovingTimeInSeconds());
    }

    public function getElapsedTimeInSeconds(): int
    {
        return $this->elapsedTimeInSeconds;
    }

    public function withElapsedTimeInSeconds(int $elapsedTimeInSeconds): self
    {
        return $this->recordUpdate(clone ($this, [
            'elapsedTimeInSeconds' => $elapsedTimeInSeconds,
        ]));
    }

    public function getElapsedTimeFormatted(): string
    {
        return $this->formatDurationAsClock($this->getElapsedTimeInSeconds());
    }

    public function getUrl(): string
    {
        return 'https://www.strava.com/activities/'.$this->getId()->toUnprefixedString();
    }

    public function getEncodedPolyline(): ?EncodedPolyline
    {
        return EncodedPolyline::fromOptionalString($this->polyline);
    }

    public function withPolyline(?string $polyline): self
    {
        return $this->recordUpdate(clone ($this, [
            'polyline' => $polyline,
        ]));
    }

    public function getDeviceName(): ?string
    {
        return $this->deviceName;
    }

    public function withDeviceName(?string $deviceName): self
    {
        return $this->recordUpdate(clone ($this, [
            'deviceName' => $deviceName,
        ]));
    }

    public function getConnectedSensors(): ?ConnectedSensors
    {
        return $this->connectedSensors;
    }

    public function getDeviceId(): RecordingDeviceId
    {
        if (null === $deviceName = $this->getDeviceName()) {
            return RecordingDeviceId::none();
        }

        return RecordingDeviceId::fromName($deviceName);
    }

    public function isCommute(): bool
    {
        return $this->isCommute;
    }

    public function withCommute(bool $isCommute): self
    {
        return $this->recordUpdate(clone ($this, [
            'isCommute' => $isCommute,
        ]));
    }

    public function isGroupActivity(): bool
    {
        return $this->isGroupActivity;
    }

    public function withGroupActivity(bool $isGroupActivity): self
    {
        return $this->recordUpdate(clone ($this, [
            'isGroupActivity' => $isGroupActivity,
        ]));
    }

    public function getWorkoutType(): ?WorkoutType
    {
        return $this->workoutType;
    }

    public function withWorkoutType(?WorkoutType $workoutType): self
    {
        return $this->recordUpdate(clone ($this, [
            'workoutType' => $workoutType,
        ]));
    }

    public function getWorkoutRpe(): ?WorkoutRpe
    {
        return $this->workoutRpe;
    }

    public function withWorkoutRpe(?WorkoutRpe $workoutRpe): self
    {
        return $this->recordUpdate(clone ($this, [
            'workoutRpe' => $workoutRpe,
        ]));
    }

    public function getWorkoutFeel(): ?WorkoutFeel
    {
        return null !== $this->workoutFeel ? WorkoutFeel::fromRaw($this->workoutFeel) : null;
    }

    public function getRawWorkoutFeel(): ?int
    {
        return $this->workoutFeel;
    }

    public function withWorkoutFeel(?int $workoutFeel): self
    {
        return $this->recordUpdate(clone ($this, [
            'workoutFeel' => $workoutFeel,
        ]));
    }

    public function getExcludedFrom(): ActivityExclusions
    {
        return $this->excludedFrom;
    }

    public function withExcludedFrom(ActivityExclusions $excludedFrom): self
    {
        return $this->recordUpdate(clone ($this, [
            'excludedFrom' => $excludedFrom,
        ]));
    }

    public function isZwiftRide(): bool
    {
        return WorldType::ZWIFT === $this->getWorldType();
    }

    public function isRouvyRide(): bool
    {
        return WorldType::ROUVY === $this->getWorldType();
    }

    public function isMyWhooshRide(): bool
    {
        return WorldType::MY_WHOOSH === $this->getWorldType();
    }

    public function getLeafletMap(): ?LeafletMap
    {
        if (!$this->getEncodedPolyline() instanceof EncodedPolyline) {
            return null;
        }
        if (!$this->isZwiftRide()) {
            return new RealWorldMap();
        }
        if (!($startingCoordinate = $this->getStartingCoordinate()) instanceof Coordinate) {
            return null;
        }

        try {
            return ZwiftMap::forStartingCoordinate($startingCoordinate);
        } catch (CouldNotDetermineZwiftMap) {
            return new RealWorldMap();
        }
    }

    public function getRouteGeography(): RouteGeography
    {
        return $this->routeGeography;
    }

    public function withRouteGeography(RouteGeography $routeGeography): self
    {
        return $this->recordUpdate(clone ($this, [
            'routeGeography' => $routeGeography,
        ]));
    }

    public function isMissingReverseGeocoding(): bool
    {
        return !$this->routeGeography->isReversedGeocoded()
            && $this->startingCoordinate instanceof Coordinate
            && $this->sportType->supportsReverseGeocoding();
    }

    public function isMissingWeather(): bool
    {
        return !$this->getWeather() instanceof Weather
            && $this->startingCoordinate instanceof Coordinate
            && $this->sportType->supportsWeather();
    }

    public function hasMappableRoute(): bool
    {
        return $this->sportType->supportsReverseGeocoding()
            && $this->hasRealWorldRoute()
            && !is_null($this->routeGeography->getStartingPointCountryCode());
    }

    public function allowsPhotoMarkerAt(?Coordinate $coordinate): bool
    {
        if (!$coordinate instanceof Coordinate) {
            return false;
        }
        if ($this->getSportType()->isVirtual()) {
            return false;
        }
        if (!$this->hasRealWorldRoute()) {
            return false;
        }

        return $this->getEncodedPolyline()->distanceInMeterTo($coordinate) <= MediaItem::MAX_DISTANCE_FROM_ROUTE_IN_METER;
    }

    /**
     * @phpstan-assert-if-true !null $this->getEncodedPolyline()
     */
    public function hasRealWorldRoute(): bool
    {
        return WorldType::REAL_WORLD === $this->worldType
            && $this->getEncodedPolyline() instanceof EncodedPolyline;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function routeSignature(): ?array
    {
        if (!$this->hasMappableRoute()) {
            return null;
        }

        return [
            'name' => $this->getName(),
            'distance' => $this->distance->toFloat(),
            'polyline' => $this->polyline,
            'routeGeography' => $this->routeGeography->jsonSerialize(),
            'sportType' => $this->sportType->value,
            'startDateTime' => $this->startDateTime->getTimestamp(),
            'isCommute' => $this->isCommute,
            'isGroupActivity' => $this->isGroupActivity,
            'workoutType' => $this->workoutType?->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updateSignature(): array
    {
        return [
            'startDateTime' => $this->startDateTime->getTimestamp(),
            'name' => $this->getOriginalName(),
            'description' => $this->description,
            'deviceName' => $this->deviceName,
            'sportType' => $this->sportType->value,
            'worldType' => $this->worldType->value,
            'distance' => $this->distance->toFloat(),
            'averageSpeed' => $this->averageSpeed->toFloat(),
            'maxSpeed' => $this->maxSpeed->toFloat(),
            'averageHeartRate' => $this->averageHeartRate,
            'maxHeartRate' => $this->maxHeartRate,
            'movingTimeInSeconds' => $this->movingTimeInSeconds,
            'elapsedTimeInSeconds' => $this->elapsedTimeInSeconds,
            'elevation' => $this->elevation->toFloat(),
            'descent' => $this->descent?->toFloat(),
            'calories' => $this->calories,
            'kilojoules' => $this->kilojoules,
            'polyline' => $this->polyline,
            'startingCoordinateLatitude' => $this->startingCoordinate?->getLatitude()->toFloat(),
            'startingCoordinateLongitude' => $this->startingCoordinate?->getLongitude()->toFloat(),
            'routeGeography' => $this->routeGeography->jsonSerialize(),
            'weather' => $this->weather,
            'gearId' => (string) $this->gearId,
            'isCommute' => $this->isCommute,
            'isGroupActivity' => $this->isGroupActivity,
            'workoutType' => $this->workoutType?->value,
            'workoutRpe' => $this->workoutRpe?->toInt(),
            'workoutFeel' => $this->workoutFeel,
            'excludedFrom' => $this->excludedFrom->toValues(),
        ];
    }

    private function recordUpdate(self $clone): self
    {
        if ($this->routeSignature() !== $clone->routeSignature()) {
            $clone->recordThat(new ActivityRouteWasUpdated());
        }
        if ($this->sportType !== $clone->sportType) {
            $clone->recordOnlyOnce(new ActivitySportTypeWasChanged($clone->getId()));
        }
        if ($this->updateSignature() !== $clone->updateSignature()) {
            $clone->recordOnlyOnce(new ActivityWasUpdated(
                activityId: $clone->getId(),
                startDate: $clone->getStartDate(),
                previousStartDate: $this->getStartDate()
            ));
        }

        return $clone;
    }

    /**
     * @return string[]
     */
    public function getSearchables(): array
    {
        return array_map(strtolower(...), array_filter([
            $this->getName(),
            $this->getRouteGeography()->getStartingPointCity(),
            $this->getRouteGeography()->getStartingPointState(),
        ]));
    }

    /**
     * @return array<string, string|int|string[]>
     */
    public function getFilterables(UnitSystem $unitSystem): array
    {
        return array_filter([
            'sportType' => $this->getSportType()->value,
            'start-date' => $this->getStartDate()->getTimestamp() * 1000, // JS timestamp is in milliseconds,
            'countryCode' => $this->getRouteGeography()->getPassedThroughCountries(),
            'zwiftWorld' => $this->isZwiftRide() ? $this->getRouteGeography()->getStartingPointState() : null,
            'isCommute' => $this->isCommute() ? 'true' : 'false',
            'isGroupActivity' => $this->isGroupActivity() ? 'true' : 'false',
            'gear' => (string) $this->getGearIdIncludingNone(),
            'workoutType' => $this->getWorkoutType()?->value,
            'device' => (string) $this->getDeviceId(),
            'distance' => (int) round($this->getDistance()->toUnitSystem($unitSystem)->toFloat() * 10), // We don't want to filter on float values, but integers instead.
            'elevation' => (int) round($this->getElevation()->toUnitSystem($unitSystem)->toFloat() * 10),
        ]);
    }

    /**
     * @return array<string, string|int|float>
     */
    public function getSortables(): array
    {
        return array_filter([
            'start-date' => $this->getStartDate()->getTimestamp(),
            'distance' => (int) ($this->getDistance()->toFloat() * 1000),
            'elevation' => (int) ($this->getElevation()->toFloat() * 1000),
            'moving-time' => $this->getMovingTimeInSeconds(),
            'elapsed-time' => $this->getElapsedTimeInSeconds(),
            'power' => $this->getAveragePower(),
            'speed' => (int) ($this->getAverageSpeed()->toFloat() * 1000),
            'heart-rate' => $this->getAverageHeartRate(),
            'calories' => $this->getCalories(),
        ]);
    }

    /**
     * @return array<string, string|int|float>
     */
    public function getSummables(UnitSystem $unitSystem): array
    {
        return [
            'distance' => round($this->getDistance()->toUnitSystem($unitSystem)->toFloat(), 2),
            'elevation' => $this->getElevation()->toUnitSystem($unitSystem)->toFloat(),
            'moving-time' => $this->getMovingTimeInSeconds() / 3600,
            'calories' => $this->getCalories() ?? 0,
        ];
    }
}
