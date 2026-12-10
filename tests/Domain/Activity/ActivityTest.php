<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityImagesHaveBeenUpdated;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ActivityRouteWasUpdated;
use App\Domain\Activity\ActivitySportTypeWasChanged;
use App\Domain\Activity\ActivityWasAdded;
use App\Domain\Activity\ActivityWasUpdated;
use App\Domain\Activity\RealWorldMap;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutRpe;
use App\Domain\Activity\WorkoutType;
use App\Domain\Activity\WorldType;
use App\Domain\Gear\GearId;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Measurement\Velocity\SecPer100Meter;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Infrastructure\ValueObject\Time\Year;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActivityTest extends TestCase
{
    public function testGetName(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withName('Zwift - Test Activity #hashtag')
            ->build();

        $this->assertEquals('Test Activity #hashtag', $activity->getName());
        $this->assertEquals('Zwift - Test Activity #hashtag', $activity->getOriginalName());

        $activity = ActivityBuilder::fromDefaults()
            ->withName('Morning ride #sfs-chain-lubed #sfs-di-2-charged #fun')
            ->build();

        $this->assertEquals('Morning ride #fun', $activity->getName());
        $this->assertEquals('Morning ride #sfs-chain-lubed #sfs-di-2-charged #fun', $activity->getOriginalName());
    }

    public function testLeafletMapWithoutStartingCoordinate(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withPolyline('line')
            ->withWorldType(WorldType::ZWIFT)
            ->build();

        $this->assertNull($activity->getLeafletMap());
    }

    public function testLeafletMapFallsBackToRealWorldWhenZwiftMapCouldNotBeDetermined(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withWorldType(WorldType::ZWIFT)
            ->withStartingCoordinate(
                Coordinate::createFromLatAndLng(Latitude::fromString('1'), Longitude::fromString('1'))
            )
            ->withPolyline('line')
            ->build();

        $this->assertInstanceOf(RealWorldMap::class, $activity->getLeafletMap());
    }

    public function testGetPaceInSecPer100Meter(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withAverageSpeed(KmPerHour::from(10))
            ->build();

        $this->assertEquals(
            SecPer100Meter::from(35.9971),
            $activity->getPaceInSecPer100Meter()
        );
    }

    public function testWithMediaItemIdsItShouldRecordThatTheImagesWereUpdated(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withMediaItemIds(MediaItemId::fromUnprefixed('one'))
            ->build();

        $updatedActivity = $activity->withMediaItemIds(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('one'), MediaItemId::fromUnprefixed('two')]));

        $this->assertEquals(
            [new ActivityImagesHaveBeenUpdated(ActivityId::fromUnprefixed('903645'), SerializableDateTime::fromString('2023-10-10'))],
            $updatedActivity->getRecordedEvents()
        );
        $this->assertEmpty($activity->getRecordedEvents());
    }

    public function testWithMediaItemIdsItShouldRecordNothingWhenTheImagesDidNotChange(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withMediaItemIds(MediaItemId::fromUnprefixed('one'))
            ->build();

        $this->assertEmpty(
            $activity->withMediaItemIds(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('one')]))->getRecordedEvents()
        );
    }

    public function testWithMediaItemIdsItShouldRecordThatTheImagesWereRemoved(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withMediaItemIds(MediaItemId::fromUnprefixed('one'))
            ->build();

        $this->assertEquals(
            [new ActivityImagesHaveBeenUpdated(ActivityId::fromUnprefixed('903645'), SerializableDateTime::fromString('2023-10-10'))],
            $activity->withMediaItemIds(MediaItemIds::empty())->getRecordedEvents()
        );
    }

    #[DataProvider('provideEnrichableActivities')]
    public function testIsMissingReverseGeocodingAndWeather(ActivityBuilder $builder, bool $isMissingReverseGeocoding, bool $isMissingWeather): void
    {
        $activity = $builder->build();

        $this->assertSame($isMissingReverseGeocoding, $activity->isMissingReverseGeocoding());
        $this->assertSame($isMissingWeather, $activity->isMissingWeather());
    }

    public static function provideEnrichableActivities(): \Generator
    {
        $withStartingCoordinate = fn (): ActivityBuilder => ActivityBuilder::fromDefaults()
            ->withSportType(SportType::WALK)
            ->withStartingCoordinate(Coordinate::createFromLatAndLng(
                Latitude::fromString('50.80'),
                Longitude::fromString('4.94'),
            ));

        yield 'neither the geocoding nor the weather came through' => [
            $withStartingCoordinate(),
            true,
            true,
        ];
        yield 'already reverse geocoded' => [
            $withStartingCoordinate()->withRouteGeography(RouteGeography::create([RouteGeography::IS_REVERSE_GEOCODED => true])),
            false,
            true,
        ];
        yield 'sport type supports neither' => [
            $withStartingCoordinate()->withSportType(SportType::VIRTUAL_RIDE),
            false,
            false,
        ];
        yield 'without starting coordinate' => [
            ActivityBuilder::fromDefaults()->withSportType(SportType::WALK),
            false,
            false,
        ];
    }

    public function testHasMappableRoute(): void
    {
        $this->assertTrue(ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withWorldType(WorldType::REAL_WORLD)
            ->withPolyline('tqafAua~y^vG{D')
            ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->build()->hasMappableRoute());
    }

    #[DataProvider('provideActivitiesThatAreNotOnTheMap')]
    public function testHasMappableRouteWhenItIsNotOnTheMap(ActivityBuilder $builder): void
    {
        $this->assertFalse($builder->build()->hasMappableRoute());
    }

    /**
     * @return \Generator<string, array{ActivityBuilder}>
     */
    public static function provideActivitiesThatAreNotOnTheMap(): \Generator
    {
        yield 'sport type does not support reverse geocoding' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->withSportType(SportType::VIRTUAL_RIDE),
        ];
        yield 'not recorded in the real world' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->withWorldType(WorldType::ZWIFT),
        ];
        yield 'without polyline' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->withPolyline(null),
        ];
        yield 'with empty polyline' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->withPolyline(''),
        ];
        yield 'without reverse geocoded country' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->withRouteGeography(RouteGeography::create([])),
        ];
    }

    public function testAllowsPhotoMarkerAt(): void
    {
        $this->assertTrue(ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withWorldType(WorldType::REAL_WORLD)
            ->withPolyline((string) EncodedPolyline::fromCoordinates([[51.51, -0.08], [51.52, -0.07]]))
            ->build()
            ->allowsPhotoMarkerAt(Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('51.515'),
                longitude: Longitude::fromString('-0.075'),
            )));
    }

    #[DataProvider('provideCoordinatesThatAllowNoPhotoMarker')]
    public function testAllowsNoPhotoMarkerAt(ActivityBuilder $builder, ?Coordinate $coordinate): void
    {
        $this->assertFalse($builder->build()->allowsPhotoMarkerAt($coordinate));
    }

    /**
     * @return \Generator<string, array{ActivityBuilder, ?Coordinate}>
     */
    public static function provideCoordinatesThatAllowNoPhotoMarker(): \Generator
    {
        $polyline = (string) EncodedPolyline::fromCoordinates([[51.51, -0.08], [51.52, -0.07]]);
        $nearTheRoute = Coordinate::createFromLatAndLng(
            latitude: Latitude::fromString('51.515'),
            longitude: Longitude::fromString('-0.075'),
        );

        yield 'without coordinate' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline($polyline),
            null,
        ];
        yield 'virtual sport type' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::VIRTUAL_RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline($polyline),
            $nearTheRoute,
        ];
        yield 'not recorded in the real world' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::ZWIFT)
                ->withPolyline($polyline),
            $nearTheRoute,
        ];
        yield 'without polyline' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline(null),
            $nearTheRoute,
        ];
        yield 'far from the route' => [
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline($polyline),
            Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('51.53'),
                longitude: Longitude::fromString('-0.08'),
            ),
        ];
    }

    #[DataProvider('provideRouteChanges')]
    public function testItShouldRecordThatTheRouteWasUpdated(callable $change): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withWorldType(WorldType::REAL_WORLD)
            ->withPolyline('tqafAua~y^vG{D')
            ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->build();

        $this->assertContainsEquals(
            new ActivityRouteWasUpdated(),
            $change($activity)->getRecordedEvents()
        );
        $this->assertEmpty($activity->getRecordedEvents());
    }

    /**
     * @return \Generator<string, array{callable(Activity): Activity}>
     */
    public static function provideRouteChanges(): \Generator
    {
        yield 'polyline' => [fn (Activity $activity): Activity => $activity->withPolyline('other-polyline')];
        yield 'route geography' => [fn (Activity $activity): Activity => $activity->withRouteGeography(
            RouteGeography::create(['country_code' => 'NL'])
        )];
        yield 'sport type' => [fn (Activity $activity): Activity => $activity->withSportType(SportType::RUN)];
        yield 'world type' => [fn (Activity $activity): Activity => $activity->withWorldType(WorldType::ZWIFT)];
        yield 'name' => [fn (Activity $activity): Activity => $activity->withName(ActivityName::fromString('Renamed'))];
        yield 'distance' => [fn (Activity $activity): Activity => $activity->withDistance(Kilometer::from(42))];
        yield 'start date' => [fn (Activity $activity): Activity => $activity->withStartDateTime(
            SerializableDateTime::fromString('2024-01-01')
        )];
        yield 'commute' => [fn (Activity $activity): Activity => $activity->withCommute(true)];
        yield 'workout type' => [fn (Activity $activity): Activity => $activity->withWorkoutType(WorkoutType::RACE)];
    }

    #[DataProvider('provideRouteNonChanges')]
    public function testItShouldNotRecordThatTheRouteWasUpdatedWhenTheRouteDidNotChange(callable $change): void
    {
        $this->assertNotContainsEquals(new ActivityRouteWasUpdated(), $change(ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withWorldType(WorldType::REAL_WORLD)
            ->withPolyline('tqafAua~y^vG{D')
            ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->build())->getRecordedEvents());
    }

    /**
     * @return \Generator<string, array{callable(Activity): Activity}>
     */
    public static function provideRouteNonChanges(): \Generator
    {
        yield 'the same polyline' => [fn (Activity $activity): Activity => $activity->withPolyline('tqafAua~y^vG{D')];
        yield 'the same route geography' => [fn (Activity $activity): Activity => $activity->withRouteGeography(
            RouteGeography::create(['country_code' => 'BE'])
        )];
        yield 'the same name' => [fn (Activity $activity): Activity => $activity->withName(
            ActivityName::fromString('Test activity')
        )];
        yield 'a property the map does not care about' => [
            fn (Activity $activity): Activity => $activity->withDeviceName('Wahoo'),
        ];
    }

    public function testItShouldNotRecordThatTheRouteWasUpdatedWhenTheActivityIsNotOnTheMap(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withWorldType(WorldType::ZWIFT)
            ->build();

        $this->assertNotContainsEquals(
            new ActivityRouteWasUpdated(),
            $activity->withName(ActivityName::fromString('Renamed'))->getRecordedEvents()
        );
    }

    public function testItShouldRecordThatTheSportTypeWasChanged(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RUN)
            ->build();

        $this->assertContainsEquals(
            new ActivitySportTypeWasChanged(ActivityId::fromUnprefixed('903645')),
            $activity->withSportType(SportType::RIDE)->getRecordedEvents()
        );
        $this->assertEmpty($activity->getRecordedEvents());
    }

    public function testItShouldNotRecordThatTheSportTypeWasChangedWhenItDidNotChange(): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RUN)
            ->build();

        $this->assertNotContainsEquals(
            new ActivitySportTypeWasChanged(ActivityId::fromUnprefixed('903645')),
            $activity
                ->withSportType(SportType::RUN)
                ->withName(ActivityName::fromString('Renamed'))
                ->getRecordedEvents()
        );
    }

    #[DataProvider('provideUpdates')]
    public function testItShouldRecordThatTheActivityWasUpdated(callable $change): void
    {
        $activity = ActivityBuilder::fromDefaults()->build();

        $this->assertContainsEquals(
            new ActivityWasUpdated(
                ActivityId::fromUnprefixed('903645'),
                SerializableDateTime::fromString('2023-10-10'),
                SerializableDateTime::fromString('2023-10-10')
            ),
            $change($activity)->getRecordedEvents()
        );
        $this->assertEmpty($activity->getRecordedEvents());
    }

    /**
     * @return \Generator<string, array{callable(Activity): Activity}>
     */
    public static function provideUpdates(): \Generator
    {
        yield 'name' => [fn (Activity $activity): Activity => $activity->withName(ActivityName::fromString('Renamed'))];
        yield 'description' => [fn (Activity $activity): Activity => $activity->withDescription('Updated')];
        yield 'device name' => [fn (Activity $activity): Activity => $activity->withDeviceName('Wahoo')];
        yield 'sport type' => [fn (Activity $activity): Activity => $activity->withSportType(SportType::RUN)];
        yield 'world type' => [fn (Activity $activity): Activity => $activity->withWorldType(WorldType::ZWIFT)];
        yield 'distance' => [fn (Activity $activity): Activity => $activity->withDistance(Kilometer::from(42))];
        yield 'elevation' => [fn (Activity $activity): Activity => $activity->withElevation(Meter::from(666))];
        yield 'descent' => [fn (Activity $activity): Activity => $activity->withDescent(Meter::from(666))];
        yield 'calories' => [fn (Activity $activity): Activity => $activity->withCalories(500)];
        yield 'average heart rate' => [fn (Activity $activity): Activity => $activity->withAverageHeartRate(140)];
        yield 'max heart rate' => [fn (Activity $activity): Activity => $activity->withMaxHeartRate(180)];
        yield 'kilojoules' => [fn (Activity $activity): Activity => $activity->withKilojoules(500)];
        yield 'average speed' => [fn (Activity $activity): Activity => $activity->withAverageSpeed(KmPerHour::from(42))];
        yield 'max speed' => [fn (Activity $activity): Activity => $activity->withMaxSpeed(KmPerHour::from(42))];
        yield 'moving time' => [fn (Activity $activity): Activity => $activity->withMovingTimeInSeconds(4242)];
        yield 'elapsed time' => [fn (Activity $activity): Activity => $activity->withElapsedTimeInSeconds(4242)];
        yield 'polyline' => [fn (Activity $activity): Activity => $activity->withPolyline('other-polyline')];
        yield 'starting coordinate' => [fn (Activity $activity): Activity => $activity->withStartingCoordinate(
            Coordinate::createFromLatAndLng(Latitude::fromString('1'), Longitude::fromString('2'))
        )];
        yield 'route geography' => [fn (Activity $activity): Activity => $activity->withRouteGeography(
            RouteGeography::create(['country_code' => 'NL'])
        )];
        yield 'gear' => [fn (Activity $activity): Activity => $activity->withGear(GearId::fromUnprefixed('42'))];
        yield 'commute' => [fn (Activity $activity): Activity => $activity->withCommute(true)];
        yield 'group activity' => [fn (Activity $activity): Activity => $activity->withGroupActivity(true)];
        yield 'workout type' => [fn (Activity $activity): Activity => $activity->withWorkoutType(WorkoutType::RACE)];
        yield 'workout rpe' => [fn (Activity $activity): Activity => $activity->withWorkoutRpe(WorkoutRpe::fromFitValue(70))];
        yield 'workout feel' => [fn (Activity $activity): Activity => $activity->withWorkoutFeel(75)];
        yield 'weather' => [fn (Activity $activity): Activity => $activity->withWeather(Weather::fromState(['temperature' => 18.3]))];
        yield 'excluded from' => [fn (Activity $activity): Activity => $activity->withExcludedFrom(
            ActivityExclusions::fromArray([ActivityExclusion::BEST_EFFORTS])
        )];
    }

    #[DataProvider('provideNonUpdates')]
    public function testItShouldRecordNothingWhenNothingChanged(callable $change): void
    {
        $this->assertEmpty($change(ActivityBuilder::fromDefaults()->build())->getRecordedEvents());
    }

    /**
     * @return \Generator<string, array{callable(Activity): Activity}>
     */
    public static function provideNonUpdates(): \Generator
    {
        // An import rewriting the same values must not invalidate anything.
        yield 'the same name' => [fn (Activity $activity): Activity => $activity->withName(
            ActivityName::fromString('Test activity')
        )];
        yield 'the same distance' => [fn (Activity $activity): Activity => $activity->withDistance(Kilometer::from(10))];
        yield 'the same calories' => [fn (Activity $activity): Activity => $activity->withCalories(0)];
        yield 'the same kilojoules' => [fn (Activity $activity): Activity => $activity->withKilojoules(null)];
        yield 'the same average heart rate' => [fn (Activity $activity): Activity => $activity->withAverageHeartRate(null)];
        yield 'the same start date' => [fn (Activity $activity): Activity => $activity->withStartDateTime(
            SerializableDateTime::fromString('2023-10-10')
        )];
        yield 'the same exclusions' => [fn (Activity $activity): Activity => $activity->withExcludedFrom(ActivityExclusions::empty())];
    }

    public function testItShouldRecordThatTheActivityWasUpdatedOnlyOnce(): void
    {
        $activity = ActivityBuilder::fromDefaults()->build();

        $this->assertEquals(
            [new ActivityWasUpdated(
                ActivityId::fromUnprefixed('903645'),
                SerializableDateTime::fromString('2023-10-10'),
                SerializableDateTime::fromString('2023-10-10')
            )],
            $activity
                ->withName(ActivityName::fromString('Renamed'))
                ->withDescription('Updated')
                ->withDeviceName('Wahoo')
                ->withMovingTimeInSeconds(4242)
                ->getRecordedEvents()
        );
    }

    public function testItShouldRecordBothYearsWhenTheActivityMovesToAnotherYear(): void
    {
        $updatedActivity = ActivityBuilder::fromDefaults()
            ->build()
            ->withStartDateTime(SerializableDateTime::fromString('2021-05-05'));

        $events = $updatedActivity->getRecordedEvents();
        $this->assertCount(1, $events);

        $event = $events[0];
        $this->assertInstanceOf(ActivityWasUpdated::class, $event);
        $this->assertEquals([Year::fromInt(2021), Year::fromInt(2023)], $event->getYears());
    }

    public function testItShouldRecordOneYearWhenTheActivityStaysInTheSameYear(): void
    {
        $updatedActivity = ActivityBuilder::fromDefaults()
            ->build()
            ->withStartDateTime(SerializableDateTime::fromString('2023-05-05'));

        $events = $updatedActivity->getRecordedEvents();
        $this->assertCount(1, $events);

        $event = $events[0];
        $this->assertInstanceOf(ActivityWasUpdated::class, $event);
        $this->assertEquals([Year::fromInt(2023)], $event->getYears());
    }

    public function testItShouldRecordThatTheRouteWasUpdatedWhenTheActivityIsCreatedOnTheMap(): void
    {
        $this->assertEquals(
            [new ActivityWasAdded(SerializableDateTime::fromString('2023-10-10')), new ActivityRouteWasUpdated()],
            ActivityBuilder::fromDefaults()
                ->withSportType(SportType::RIDE)
                ->withWorldType(WorldType::REAL_WORLD)
                ->withPolyline('tqafAua~y^vG{D')
                ->withRouteGeography(RouteGeography::create(['country_code' => 'BE']))->buildAsNewlyCreated()->getRecordedEvents()
        );
    }

    public function testItShouldOnlyRecordThatTheActivityWasAddedWhenItIsCreatedOffTheMap(): void
    {
        $this->assertEquals(
            [new ActivityWasAdded(SerializableDateTime::fromString('2023-10-10'))],
            ActivityBuilder::fromDefaults()->buildAsNewlyCreated()->getRecordedEvents()
        );
    }

    #[DataProvider('provideAthleteCounts')]
    public function testItShouldDeriveGroupActivityFromAthleteCount(?int $athleteCount, bool $expected): void
    {
        $rawData = Json::decode(file_get_contents(__DIR__.'/fixtures/raw-strava-activity.json') ?: '');
        if (is_null($athleteCount)) {
            unset($rawData['athlete_count']);
        } else {
            $rawData['athlete_count'] = $athleteCount;
        }

        $this->assertEquals($expected, Activity::createFromRawStravaData($rawData)->isGroupActivity());
    }

    /**
     * @return \Generator<string, array{?int, bool}>
     */
    public static function provideAthleteCounts(): \Generator
    {
        yield 'solo' => [1, false];
        yield 'with one other athlete' => [2, true];
        yield 'group ride' => [42, true];
        yield 'not reported by Strava' => [null, false];
    }
}
