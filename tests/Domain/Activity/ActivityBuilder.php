<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutRpe;
use App\Domain\Activity\WorkoutType;
use App\Domain\Activity\WorldType;
use App\Domain\Gear\GearId;
use App\Domain\Gear\Sensor\ConnectedSensors;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\String\ExternalReferenceId;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final class ActivityBuilder
{
    private ActivityId $activityId;
    private SerializableDateTime $startDateTime;
    private SportType $sportType = SportType::RIDE;
    private WorldType $worldType = WorldType::REAL_WORLD;
    private ImportSource $importSource = ImportSource::STRAVA_API;
    private ?ExternalReferenceId $externalReferenceId;
    private ActivityName $name;
    private string $description = '';
    private Kilometer $distance;
    private Meter $elevation;
    private ?Meter $descent = null;
    private ?Coordinate $startingCoordinate = null;
    private ?int $calories = 0;
    private ?int $kilojoules = null;
    private ?int $averagePower = null;
    private ?int $maxPower = null;
    private KmPerHour $averageSpeed;
    private KmPerHour $maxSpeed;
    private ?int $averageHeartRate = null;
    private ?int $maxHeartRate = null;
    private ?int $averageCadence = null;
    private int $movingTimeInSeconds = 10;
    private int $elapsedTimeInSeconds = 10;
    private ?string $deviceName = null;
    private ?ConnectedSensors $connectedSensors = null;
    /** @var array<MediaItemId> */
    private array $mediaItemIds = [];
    private ?string $polyline = null;
    private RouteGeography $routeGeography;
    private ?Weather $weather = null;
    private ?GearId $gearId = null;
    private bool $isCommute = false;
    private bool $isGroupActivity = false;
    private ?WorkoutType $workoutType = null;
    private ?WorkoutRpe $workoutRpe = null;
    private ?int $workoutFeel = null;
    private ActivityExclusions $excludedFrom;

    private function __construct()
    {
        $this->activityId = ActivityId::fromUnprefixed('903645');
        $this->startDateTime = SerializableDateTime::fromString('2023-10-10');
        $this->name = ActivityName::fromString('Test activity');
        $this->distance = Kilometer::from(10);
        $this->elevation = Meter::from(0);
        $this->averageSpeed = KmPerHour::from(0);
        $this->maxSpeed = KmPerHour::from(0);
        $this->routeGeography = RouteGeography::create([]);
        $this->excludedFrom = ActivityExclusions::empty();
        $this->externalReferenceId = ExternalReferenceId::fromString('1234567');
    }

    public static function fromDefaults(): self
    {
        return new self();
    }

    public function buildAsNewlyCreated(): Activity
    {
        return Activity::create(
            activityId: $this->activityId,
            startDateTime: $this->startDateTime,
            sportType: $this->sportType,
            worldType: $this->worldType,
            importSource: $this->importSource,
            externalReferenceId: $this->externalReferenceId,
            name: $this->name,
            description: $this->description,
            distance: $this->distance,
            elevation: $this->elevation,
            descent: $this->descent,
            startingCoordinate: $this->startingCoordinate,
            calories: $this->calories,
            kilojoules: $this->kilojoules,
            averagePower: $this->averagePower,
            maxPower: $this->maxPower,
            averageSpeed: $this->averageSpeed,
            maxSpeed: $this->maxSpeed,
            averageHeartRate: $this->averageHeartRate,
            maxHeartRate: $this->maxHeartRate,
            averageCadence: $this->averageCadence,
            movingTimeInSeconds: $this->movingTimeInSeconds,
            elapsedTimeInSeconds: $this->elapsedTimeInSeconds,
            deviceName: $this->deviceName,
            connectedSensors: $this->connectedSensors,
            mediaItemIds: MediaItemIds::fromArray($this->mediaItemIds),
            polyline: $this->polyline,
            routeGeography: $this->routeGeography,
            weather: $this->weather instanceof Weather ? Json::encode($this->weather) : null,
            gearId: $this->gearId,
            isCommute: $this->isCommute,
            isGroupActivity: $this->isGroupActivity,
            workoutType: $this->workoutType,
            workoutRpe: $this->workoutRpe,
            workoutFeel: $this->workoutFeel,
        );
    }

    public function build(): Activity
    {
        return Activity::fromState(
            activityId: $this->activityId,
            startDateTime: $this->startDateTime,
            sportType: $this->sportType,
            worldType: $this->worldType,
            importSource: $this->importSource,
            externalReferenceId: $this->externalReferenceId,
            name: $this->name,
            description: $this->description,
            distance: $this->distance,
            elevation: $this->elevation,
            descent: $this->descent,
            startingCoordinate: $this->startingCoordinate,
            calories: $this->calories,
            kilojoules: $this->kilojoules,
            averagePower: $this->averagePower,
            maxPower: $this->maxPower,
            averageSpeed: $this->averageSpeed,
            maxSpeed: $this->maxSpeed,
            averageHeartRate: $this->averageHeartRate,
            maxHeartRate: $this->maxHeartRate,
            averageCadence: $this->averageCadence,
            movingTimeInSeconds: $this->movingTimeInSeconds,
            elapsedTimeInSeconds: $this->elapsedTimeInSeconds,
            deviceName: $this->deviceName,
            connectedSensors: $this->connectedSensors,
            mediaItemIds: MediaItemIds::fromArray($this->mediaItemIds),
            polyline: $this->polyline,
            routeGeography: $this->routeGeography,
            weather: $this->weather instanceof Weather ? Json::encode($this->weather) : null,
            gearId: $this->gearId,
            isCommute: $this->isCommute,
            isGroupActivity: $this->isGroupActivity,
            workoutType: $this->workoutType,
            workoutRpe: $this->workoutRpe,
            workoutFeel: $this->workoutFeel,
            excludedFrom: $this->excludedFrom,
        );
    }

    public function withActivityId(ActivityId $activityId): self
    {
        $this->activityId = $activityId;

        return $this;
    }

    public function withName(string $name): self
    {
        $this->name = ActivityName::fromString($name);

        return $this;
    }

    public function withDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function withStartDateTime(SerializableDateTime $startDateTime): self
    {
        $this->startDateTime = $startDateTime;

        return $this;
    }

    public function withAveragePower(int $averagePower): self
    {
        $this->averagePower = $averagePower;

        return $this;
    }

    public function withKilojoules(?int $kilojoules): self
    {
        $this->kilojoules = $kilojoules;

        return $this;
    }

    public function withMovingTimeInSeconds(int $movingTimeInSeconds): self
    {
        $this->movingTimeInSeconds = $movingTimeInSeconds;

        return $this;
    }

    public function withCalories(?int $calories): self
    {
        $this->calories = $calories;

        return $this;
    }

    public function withElapsedTimeInSeconds(int $elapsedTimeInSeconds): self
    {
        $this->elapsedTimeInSeconds = $elapsedTimeInSeconds;

        return $this;
    }

    public function withAverageHeartRate(?int $averageHeartRate): self
    {
        $this->averageHeartRate = $averageHeartRate;

        return $this;
    }

    public function withGearId(GearId $gearId): self
    {
        $this->gearId = $gearId;

        return $this;
    }

    public function withoutGearId(): self
    {
        $this->gearId = null;

        return $this;
    }

    public function withRouteGeography(RouteGeography $routeGeography): self
    {
        $this->routeGeography = $routeGeography;

        return $this;
    }

    public function withWeather(?Weather $weather): self
    {
        $this->weather = $weather;

        return $this;
    }

    public function withStartingCoordinate(Coordinate $coordinate): self
    {
        $this->startingCoordinate = $coordinate;

        return $this;
    }

    public function withDeviceName(string $deviceName): self
    {
        $this->deviceName = $deviceName;

        return $this;
    }

    public function withoutDeviceName(): self
    {
        $this->deviceName = null;

        return $this;
    }

    public function withConnectedSensors(ConnectedSensors $connectedSensors): self
    {
        $this->connectedSensors = $connectedSensors;

        return $this;
    }

    public function withoutConnectedSensors(): self
    {
        $this->connectedSensors = null;

        return $this;
    }

    public function withIsCommute(bool $isCommute): self
    {
        $this->isCommute = $isCommute;

        return $this;
    }

    public function withIsGroupActivity(bool $isGroupActivity): self
    {
        $this->isGroupActivity = $isGroupActivity;

        return $this;
    }

    public function withSportType(SportType $sportType): self
    {
        $this->sportType = $sportType;

        return $this;
    }

    public function withPolyline(?string $polyline): self
    {
        $this->polyline = $polyline;

        return $this;
    }

    public function withDistance(Kilometer $distance): self
    {
        $this->distance = $distance;

        return $this;
    }

    public function withElevation(Meter $elevation): self
    {
        $this->elevation = $elevation;

        return $this;
    }

    public function withDescent(?Meter $descent): self
    {
        $this->descent = $descent;

        return $this;
    }

    public function withMediaItemIds(MediaItemId ...$mediaItemIds): self
    {
        $this->mediaItemIds = $mediaItemIds;

        return $this;
    }

    public function withWorldType(WorldType $worldType): self
    {
        $this->worldType = $worldType;

        return $this;
    }

    public function withImportSource(ImportSource $importSource): self
    {
        $this->importSource = $importSource;

        return $this;
    }

    public function withExternalReferenceId(?ExternalReferenceId $externalReferenceId): self
    {
        $this->externalReferenceId = $externalReferenceId;

        return $this;
    }

    public function withMaxPower(int $maxPower): self
    {
        $this->maxPower = $maxPower;

        return $this;
    }

    public function withMaxSpeed(KmPerHour $maxSpeed): self
    {
        $this->maxSpeed = $maxSpeed;

        return $this;
    }

    public function withMaxHeartRate(int $maxHeartRate): self
    {
        $this->maxHeartRate = $maxHeartRate;

        return $this;
    }

    public function withAverageCadence(int $averageCadence): self
    {
        $this->averageCadence = $averageCadence;

        return $this;
    }

    public function withWorkoutType(WorkoutType $workoutType): self
    {
        $this->workoutType = $workoutType;

        return $this;
    }

    public function withWorkoutRpe(?WorkoutRpe $workoutRpe): self
    {
        $this->workoutRpe = $workoutRpe;

        return $this;
    }

    public function withWorkoutFeel(?int $workoutFeel): self
    {
        $this->workoutFeel = $workoutFeel;

        return $this;
    }

    public function withExcludedFrom(ActivityExclusion ...$exclusions): self
    {
        $this->excludedFrom = ActivityExclusions::fromArray($exclusions);

        return $this;
    }

    public function withAverageSpeed(KmPerHour $averageSpeed): self
    {
        $this->averageSpeed = $averageSpeed;

        return $this;
    }
}
