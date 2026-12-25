<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Overview;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\DbalActivityRepository;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\Overview\ActivityOverviewFilters;
use App\Domain\Activity\Overview\ActivityOverviewItem;
use App\Domain\Activity\Overview\ActivityOverviewRepository;
use App\Domain\Activity\Overview\DbalActivityOverviewRepository;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Gear\DbalGearRepository;
use App\Domain\Gear\GearId;
use App\Domain\Gear\GearRepository;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemRepository;
use App\Infrastructure\Eventing\EventBus;
use App\Infrastructure\Repository\Pagination;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Gear\GearBuilder;
use App\Tests\Infrastructure\Eventing\SpyEventBus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

class DbalActivityOverviewRepositoryTest extends ContainerTestCase
{
    private ActivityOverviewRepository $activityOverviewRepository;
    private ActivityRepository $activityRepository;
    private GearRepository $gearRepository;

    public function testFindMapsRowToOverviewItem(): void
    {
        $this->gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('99'))
                ->withName('Trail Shoes')
                ->build()
        );

        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('42'))
                ->withName('Morning Run')
                ->withSportType(SportType::RUN)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-04 10:00:00'))
                ->withImportSource(ImportSource::MANUAL)
                ->withGearId(GearId::fromUnprefixed('99'))
                ->withDeviceName('Garmin Forerunner')
                ->withIsCommute(true)
                ->withMediaItemIds(
                    MediaItemId::fromUnprefixed('1'),
                    MediaItemId::fromUnprefixed('2'),
                    MediaItemId::fromUnprefixed('3'),
                )
                ->build(),
            ['raw' => 'data'],
        ));

        $overview = $this->activityOverviewRepository->find(
            Pagination::fromOffsetAndLimit(0, 10),
            ActivityOverviewFilters::fromRequest(new Request())
        );

        $this->assertEquals(
            [
                ActivityOverviewItem::fromState(
                    activityId: ActivityId::fromUnprefixed('42'),
                    name: ActivityName::fromString('Morning Run'),
                    sportType: SportType::RUN,
                    startDate: SerializableDateTime::fromString('2026-06-04 10:00:00'),
                    importSource: ImportSource::MANUAL,
                    gearName: 'Trail Shoes',
                    deviceName: 'Garmin Forerunner',
                    isCommute: true,
                    totalImageCount: 3,
                    canBeEnriched: false,
                ),
            ],
            $overview->getItems()
        );
        $this->assertEquals(1, $overview->getTotal());
    }

    #[DataProvider('provideEnrichableActivities')]
    public function testFindFlagsActivitiesThatCanBeEnriched(ActivityBuilder $builder, bool $expected): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState($builder->build(), []));

        $overview = $this->activityOverviewRepository->find(
            Pagination::fromOffsetAndLimit(0, 10),
            ActivityOverviewFilters::fromRequest(new Request())
        );

        $this->assertSame($expected, $overview->getItems()[0]->canBeEnriched());

        $withMissingData = $this->activityOverviewRepository->find(
            pagination: Pagination::fromOffsetAndLimit(
                offset: 0,
                limit: 10,
            ),
            filters: ActivityOverviewFilters::fromRequest(new Request(query: ['filters' => ['hasMissingData' => 'true']])),
        );
        $this->assertSame((int) $expected, $withMissingData->getTotal());

        $withoutMissingData = $this->activityOverviewRepository->find(
            pagination: Pagination::fromOffsetAndLimit(
                offset: 0,
                limit: 10,
            ),
            filters: ActivityOverviewFilters::fromRequest(new Request(query: ['filters' => ['hasMissingData' => 'false']])),
        );
        $this->assertSame((int) !$expected, $withoutMissingData->getTotal());
    }

    /**
     * @return iterable<string, array{ActivityBuilder, bool}>
     */
    public static function provideEnrichableActivities(): iterable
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
        ];
        yield 'already reverse geocoded but still without weather' => [
            $withStartingCoordinate()->withRouteGeography(RouteGeography::create([RouteGeography::IS_REVERSE_GEOCODED => true])),
            true,
        ];
        yield 'has weather but is not reverse geocoded' => [
            $withStartingCoordinate()->withWeather(Weather::fromState(['temperature_2m' => 18.5])),
            true,
        ];
        yield 'both reverse geocoded and with weather' => [
            $withStartingCoordinate()
                ->withRouteGeography(RouteGeography::create([RouteGeography::IS_REVERSE_GEOCODED => true]))
                ->withWeather(Weather::fromState(['temperature_2m' => 18.5])),
            false,
        ];
        yield 'sport type supports neither' => [
            $withStartingCoordinate()->withSportType(SportType::VIRTUAL_RIDE),
            false,
        ];
        yield 'without starting coordinate' => [
            ActivityBuilder::fromDefaults()->withSportType(SportType::WALK),
            false,
        ];
    }

    /**
     * @param list<string> $expectedNames
     */
    #[DataProvider('providePaginationScenarios')]
    public function testFindOrdersByStartDateDescAndPaginates(
        Pagination $pagination,
        array $expectedNames,
        int $expectedTotal,
    ): void {
        $this->seedThreeActivities();

        $overview = $this->activityOverviewRepository->find($pagination, ActivityOverviewFilters::fromRequest(new Request()));

        $this->assertSame(
            $expectedNames,
            array_map(
                static fn (ActivityOverviewItem $item): string => $item->getName(),
                $overview->getItems()
            )
        );
        $this->assertEquals($expectedTotal, $overview->getTotal());
        $this->assertEquals($pagination, $overview->getPagination());
    }

    /**
     * @return iterable<string, array{Pagination, list<string>, int}>
     */
    public static function providePaginationScenarios(): iterable
    {
        yield 'first page is ordered most recent first' => [
            Pagination::fromOffsetAndLimit(0, 2),
            ['Newest', 'Middle'],
            3,
        ];

        yield 'second page returns the remainder while total stays the same' => [
            Pagination::fromOffsetAndLimit(2, 2),
            ['Oldest'],
            3,
        ];

        yield 'a single page can hold everything' => [
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest', 'Middle', 'Oldest'],
            3,
        ];

        yield 'an offset past the end yields no items but still reports the total' => [
            Pagination::fromOffsetAndLimit(10, 10),
            [],
            3,
        ];
    }

    public function testSearchMapsRowToOverviewItem(): void
    {
        $this->gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('99'))
                ->withName('Trail Shoes')
                ->build()
        );

        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('42'))
                ->withName('Morning Run')
                ->withSportType(SportType::RUN)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-04 10:00:00'))
                ->withImportSource(ImportSource::MANUAL)
                ->withGearId(GearId::fromUnprefixed('99'))
                ->withDeviceName('Garmin Forerunner')
                ->withIsCommute(true)
                ->withMediaItemIds(
                    MediaItemId::fromUnprefixed('1'),
                    MediaItemId::fromUnprefixed('2'),
                    MediaItemId::fromUnprefixed('3'),
                )
                ->build(),
            ['raw' => 'data'],
        ));

        $this->assertEquals(
            [
                ActivityOverviewItem::fromState(
                    activityId: ActivityId::fromUnprefixed('42'),
                    name: ActivityName::fromString('Morning Run'),
                    sportType: SportType::RUN,
                    startDate: SerializableDateTime::fromString('2026-06-04 10:00:00'),
                    importSource: ImportSource::MANUAL,
                    gearName: 'Trail Shoes',
                    deviceName: 'Garmin Forerunner',
                    isCommute: true,
                    totalImageCount: 3,
                    canBeEnriched: false,
                ),
            ],
            $this->activityOverviewRepository->search('Morning', 10)
        );
    }

    /**
     * @param list<string> $expectedNames
     */
    #[DataProvider('provideSearchQueries')]
    public function testSearchMatchesTokensAcrossFields(string $query, array $expectedNames): void
    {
        $this->seedSearchableActivities();

        $this->assertSame(
            $expectedNames,
            array_map(
                static fn (ActivityOverviewItem $item): string => $item->getName(),
                $this->activityOverviewRepository->search($query, 10)
            )
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearchQueries(): iterable
    {
        yield 'matches on name, case-insensitively, most recent first' => [
            'morning',
            ['Morning Swim', 'Morning Run'],
        ];

        yield 'matches on activity id' => [
            '200',
            ['Evening Ride'],
        ];

        yield 'matches on sport type' => [
            'Swim',
            ['Morning Swim'],
        ];

        yield 'matches on start date' => [
            '2026-06-01',
            ['Morning Run'],
        ];

        yield 'all tokens must match the same activity' => [
            'morning run',
            ['Morning Run'],
        ];

        yield 'tokens matching different activities yield nothing' => [
            'morning ride',
            [],
        ];

        yield 'a query without matches yields nothing' => [
            'nonexistent',
            [],
        ];

        yield 'a blank query yields nothing' => [
            '   ',
            [],
        ];
    }

    public function testSearchRespectsTheLimit(): void
    {
        $this->seedSearchableActivities();

        $this->assertSame(
            ['Morning Swim'],
            array_map(
                static fn (ActivityOverviewItem $item): string => $item->getName(),
                $this->activityOverviewRepository->search('morning', 1)
            )
        );
    }

    public function testFindReturnsAnEmptyOverviewWhenThereIsNoData(): void
    {
        $overview = $this->activityOverviewRepository->find(
            Pagination::fromOffsetAndLimit(0, 10),
            ActivityOverviewFilters::fromRequest(new Request())
        );

        $this->assertTrue($overview->isEmpty());
        $this->assertSame([], $overview->getItems());
        $this->assertEquals(0, $overview->getTotal());
    }

    /**
     * @param array<string, string> $filters
     * @param list<string>          $expectedNames
     */
    #[DataProvider('provideFilterScenarios')]
    public function testFindAppliesFilters(
        array $filters,
        Pagination $pagination,
        array $expectedNames,
        int $expectedTotal,
    ): void {
        $this->seedThreeActivities();

        $overview = $this->activityOverviewRepository->find(
            $pagination,
            ActivityOverviewFilters::fromRequest(new Request(query: ['filters' => $filters]))
        );

        $this->assertSame(
            $expectedNames,
            array_map(
                static fn (ActivityOverviewItem $item): string => $item->getName(),
                $overview->getItems()
            )
        );
        $this->assertEquals($expectedTotal, $overview->getTotal());
    }

    /**
     * @return iterable<string, array{array<string, string>, Pagination, list<string>, int}>
     */
    public static function provideFilterScenarios(): iterable
    {
        yield 'a sport type filter narrows both the items and the total' => [
            ['sportType' => 'Run'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest', 'Oldest'],
            2,
        ];

        yield 'a sport type filter combines with pagination while the total keeps reflecting the filter' => [
            ['sportType' => 'Run'],
            Pagination::fromOffsetAndLimit(0, 1),
            ['Newest'],
            2,
        ];

        yield 'a gear filter narrows the items' => [
            ['gear' => 'gear-99'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Oldest'],
            1,
        ];

        yield 'the unspecified gear filter narrows the items to activities without gear' => [
            ['gear' => 'gear-none'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest'],
            1,
        ];

        yield 'a device filter narrows the items' => [
            ['device' => 'Wahoo Elemnt'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Middle'],
            1,
        ];

        yield 'the unspecified device filter narrows the items to activities without a device' => [
            ['device' => 'recordingDevice-none'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest'],
            1,
        ];

        yield 'an import source filter narrows the items' => [
            ['importSource' => 'stravaApi'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Oldest'],
            1,
        ];

        yield 'an excluded from filter narrows the items to the excluded activities' => [
            ['excludedFrom' => 'peakPowerOutputs'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Middle'],
            1,
        ];

        yield 'an excluded from filter without excluded activities yields an empty overview' => [
            ['excludedFrom' => 'bestEfforts'],
            Pagination::fromOffsetAndLimit(0, 10),
            [],
            0,
        ];

        yield 'a has images filter narrows the items to activities with images' => [
            ['hasImages' => 'true'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Middle'],
            1,
        ];

        yield 'a has no images filter narrows the items to activities without images' => [
            ['hasImages' => 'false'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest', 'Oldest'],
            2,
        ];

        yield 'filters combine' => [
            ['sportType' => 'Run', 'importSource' => 'gpxFile'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest'],
            1,
        ];

        yield 'filters that match nothing yield an empty overview' => [
            ['sportType' => 'Ride', 'gear' => 'gear-99'],
            Pagination::fromOffsetAndLimit(0, 10),
            [],
            0,
        ];

        yield 'an invalid filter value behaves as if no filter was applied' => [
            ['sportType' => 'bogus'],
            Pagination::fromOffsetAndLimit(0, 10),
            ['Newest', 'Middle', 'Oldest'],
            3,
        ];
    }

    private function seedThreeActivities(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Oldest')
                ->withSportType(SportType::RUN)
                ->withGearId(GearId::fromUnprefixed('99'))
                ->withDeviceName('Garmin Forerunner')
                ->withImportSource(ImportSource::STRAVA_API)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-01 08:00:00'))
                ->build(),
            [],
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withName('Middle')
                ->withSportType(SportType::RIDE)
                ->withGearId(GearId::fromUnprefixed('100'))
                ->withDeviceName('Wahoo Elemnt')
                ->withImportSource(ImportSource::FIT_FILE)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-02 08:00:00'))
                ->withExcludedFrom(ActivityExclusion::PEAK_POWER_OUTPUTS)
                ->withMediaItemIds(MediaItemId::fromUnprefixed('1'))
                ->build(),
            [],
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('3'))
                ->withName('Newest')
                ->withSportType(SportType::RUN)
                ->withImportSource(ImportSource::GPX_FILE)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-03 08:00:00'))
                ->build(),
            [],
        ));
    }

    private function seedSearchableActivities(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('100'))
                ->withName('Morning Run')
                ->withSportType(SportType::RUN)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-01 08:00:00'))
                ->build(),
            [],
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('200'))
                ->withName('Evening Ride')
                ->withSportType(SportType::RIDE)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-02 08:00:00'))
                ->build(),
            [],
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('300'))
                ->withName('Morning Swim')
                ->withSportType(SportType::POOL_SWIM)
                ->withStartDateTime(SerializableDateTime::fromString('2026-06-03 08:00:00'))
                ->build(),
            [],
        ));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->activityRepository = new DbalActivityRepository(
            $this->getConnection(),
            new SpyEventBus(),
        );
        $this->activityOverviewRepository = new DbalActivityOverviewRepository(
            $this->getConnection(),
        );
        $this->gearRepository = new DbalGearRepository(
            $this->getConnection(),
            $this->getContainer()->get(EventBus::class),
            $this->getContainer()->get(MediaItemRepository::class),
        );
    }
}
