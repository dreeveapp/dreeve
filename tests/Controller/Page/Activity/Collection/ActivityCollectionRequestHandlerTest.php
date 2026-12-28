<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\Activity\Collection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Collection\ActivityCollectionBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;
use Symfony\Component\DomCrawler\Crawler;

class ActivityCollectionRequestHandlerTest extends AdminWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('b3c1e0f2-53a7-11ee-a5e1-9a34a3268d74'))
            ->withPath(MediaItemPath::fromString('activities/b3c1e0f2-53a7-11ee-a5e1-9a34a3268d74.jpg'))
            ->withCoordinate(Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('51.20081'),
                longitude: Longitude::fromString('3.18339'),
            ))
            ->build()
        );
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $activityWithRawData = $activityRepository->findWithRawData(ActivityId::fromUnprefixed('9830227112'));
        $activityRepository->update(ActivityWithRawData::fromState(
            activity: $activityWithRawData->getActivity()->withMediaItemIds(MediaItemIds::fromArray([
                MediaItemId::fromUnprefixed('b3c1e0f2-53a7-11ee-a5e1-9a34a3268d74'),
            ])),
            rawData: $activityWithRawData->getRawData(),
        ));
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Summer trip')
            ->withDescription('A week of cycling in the sun')
            ->withType(ActivityCollectionType::OTHER)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('9756441741'),
                ActivityId::fromUnprefixed('9830227112'),
                ActivityId::fromUnprefixed('8756441741'),
                ActivityId::fromUnprefixed('deleted'),
            ]))
            ->build());

        $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'activity-collections.1.auth=anon',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activity.collections.1, activity.route, activities.9756441741, activities.9830227112, activities.8756441741, activities.deleted, media.items.b3c1e0f2-53a7-11ee-a5e1-9a34a3268d74, media.items.aea2d7b4-53a7-11ee-a5e1-9a34a3268d74',
        );
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderTrip(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Week in Bruges')
            ->withType(ActivityCollectionType::TRIP)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('9830227167'),
                ActivityId::fromUnprefixed('9830227112'),
                ActivityId::fromUnprefixed('9830232182'),
            ]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Trip', $crawler->filter('span.pill--neutral')->text());
        $this->assertStringContainsString('Days away', $crawler->text());
        $this->assertStringContainsString('3 activities', $crawler->text());
        $this->assertStringContainsString('6 rest days', $crawler->text());
        $this->assertStringContainsString('Moving time', $crawler->text());
        $this->assertStringContainsString('"showStartMarker":false', (string) $crawler->filter('[data-leaflet]')->attr('data-leaflet'));
    }

    public function testRenderEvent(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Tour of Flanders')
            ->withType(ActivityCollectionType::EVENT)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('9830227167'),
                ActivityId::fromUnprefixed('9830227112'),
                ActivityId::fromUnprefixed('9830232182'),
            ]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Event', $crawler->filter('span.pill--neutral')->text());
        $this->assertSame('Stages', $crawler->filter('details h3')->text());
        $this->assertStringContainsString('Total time', $crawler->text());
        $this->assertStringNotContainsString('Days away', $crawler->text());
        $this->assertCount(3, $crawler->filter('table.data-table tbody tr'));
        $this->assertSame(
            ['start-date', 'distance', 'elevation', 'elapsed-time'],
            $crawler->filter('table[data-sortable-table] th[data-dataTable-sort]')->extract(['data-datatable-sort']),
        );
        $sortValues = Json::decode((string) $crawler->filter('table.data-table tbody tr')->first()->attr('data-sort-values'));
        $this->assertArrayHasKey('elapsed-time', $sortValues);
        $this->assertStringContainsString('"showStartMarker":true', (string) $crawler->filter('[data-leaflet]')->attr('data-leaflet'));
    }

    public function testRenderRace(): void
    {
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        foreach ([
            '1' => ['2023-04-01 10:00:00', 2712, 165, 12.4],
            '2' => ['2024-04-01 10:00:00', 2525, null, null],
            '3' => ['2025-04-01 10:00:00', 2525, 171, 18.6],
        ] as $activityId => [$startDateTime, $elapsedTimeInSeconds, $averageHeartRate, $temperature]) {
            $activityRepository->add(ActivityWithRawData::fromState(
                activity: ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                    ->withName('Local 10k '.$activityId)
                    ->withSportType(SportType::RUN)
                    ->withStartDateTime(SerializableDateTime::fromString($startDateTime))
                    ->withAverageSpeed(KmPerHour::from(15))
                    ->withMovingTimeInSeconds(2400)
                    ->withElapsedTimeInSeconds($elapsedTimeInSeconds)
                    ->withAverageHeartRate($averageHeartRate)
                    ->build()
                    ->withWeather(null === $temperature ? null : Weather::fromState([
                        'temperature_2m' => $temperature,
                        'weathercode' => 0,
                    ])),
                rawData: [],
            ));
        }
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Local 10k')
            ->withType(ActivityCollectionType::RACE)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('1'),
                ActivityId::fromUnprefixed('2'),
                ActivityId::fromUnprefixed('3'),
            ]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Race', $crawler->filter('span.pill--neutral')->text());
        $this->assertStringContainsString('Races 3', $crawler->text());
        $this->assertStringContainsString('Best time 42:05', $crawler->text());
        $this->assertStringNotContainsString('days', $crawler->text());
        $this->assertSame('Results', $crawler->filter('details h3')->text());
        $this->assertSame(
            ['Date', 'Activity', 'Distance', 'Time', 'Pace', 'HR', 'Elevation', 'Weather'],
            $crawler->filter('table.data-table thead th')->each(static fn (Crawler $cell): string => $cell->text()),
        );
        $this->assertSame(
            ['Local 10k 3', 'Local 10k 2', 'Local 10k 1'],
            $crawler->filter('table.data-table tbody tr td:nth-child(2)')->each(static fn (Crawler $cell): string => $cell->text()),
        );
        $this->assertSame(
            ['42:05'],
            $crawler->filter('table.data-table td.text-primary')->each(static fn (Crawler $cell): string => $cell->text()),
        );
        $this->assertSame(
            'Local 10k 2',
            $crawler->filter('table.data-table tbody tr:has(td.text-primary) td:nth-child(2)')->text(),
        );
        $this->assertSame(
            ['4:13/km', '4:13/km', '4:31/km'],
            $crawler->filter('table.data-table tbody tr td:nth-child(5)')->each(static fn (Crawler $cell): string => $cell->text()),
        );
        $sortValues = Json::decode((string) $crawler->filter('table.data-table tbody tr')->first()->attr('data-sort-values'));
        $this->assertSame(2525, $sortValues['elapsed-time']);

        $chart = Json::decode((string) $crawler->filter('[data-echarts-options]')->attr('data-echarts-options'));
        $this->assertSame(
            [
                'Race time' => [['2023-04-01', 2712], ['2024-04-01', 2525], ['2025-04-01', 2525]],
                'Average heart rate' => [['2023-04-01', 165], ['2025-04-01', 171]],
                'Temperature' => [['2023-04-01', 12], ['2025-04-01', 19]],
            ],
            array_map(
                static fn (array $data): array => array_column($data, 'value'),
                array_column($chart['series'], 'data', 'name'),
            ),
        );
        $this->assertSame([0, 1, 2], array_column($chart['series'], 'yAxisIndex'));
        $this->assertSame(['show' => true, 'selected' => ['Temperature' => false]], $chart['legend']);
        $this->assertSame('Temperature: <strong>12°C</strong>', $chart['series'][2]['data'][0]['tooltip']);
        $this->assertSame('01-04-2023', $chart['series'][2]['data'][0]['date']);
    }

    public function testRenderRaceWithoutHeartRatesAndWeather(): void
    {
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        foreach (['1' => '2024-04-01 10:00:00', '2' => '2025-04-01 10:00:00'] as $activityId => $startDateTime) {
            $activityRepository->add(ActivityWithRawData::fromState(
                activity: ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                    ->withStartDateTime(SerializableDateTime::fromString($startDateTime))
                    ->build(),
                rawData: [],
            ));
        }
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withType(ActivityCollectionType::RACE)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('1'),
                ActivityId::fromUnprefixed('2'),
            ]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $chart = Json::decode((string) $crawler->filter('[data-echarts-options]')->attr('data-echarts-options'));
        $this->assertSame(['Race time'], array_column($chart['series'], 'name'));
        $this->assertCount(1, $chart['yAxis']);
        $this->assertSame(['show' => false], $chart['legend']);
    }

    public function testRenderRaceWithOneRace(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withType(ActivityCollectionType::RACE)
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('9830227112')]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[data-echarts-options]'));
    }

    public function testRenderRaceWithRaceDistance(): void
    {
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        foreach ([
            '1' => ['2024-04-01 10:00:00', 10.4, 3000],
            '2' => ['2025-04-01 10:00:00', 9.7, 2500],
        ] as $activityId => [$startDateTime, $distanceInKilometer, $elapsedTimeInSeconds]) {
            $activityRepository->add(ActivityWithRawData::fromState(
                activity: ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                    ->withSportType(SportType::RUN)
                    ->withStartDateTime(SerializableDateTime::fromString($startDateTime))
                    ->withDistance(Kilometer::from($distanceInKilometer))
                    ->withAverageSpeed(KmPerHour::from(15))
                    ->withMovingTimeInSeconds(2400)
                    ->withElapsedTimeInSeconds($elapsedTimeInSeconds)
                    ->build(),
                rawData: [],
            ));
        }
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Local 10k')
            ->withType(ActivityCollectionType::RACE)
            ->withRaceDistance(Mile::from(6.2))
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('1'),
                ActivityId::fromUnprefixed('2'),
            ]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Race distance 6.2 mi', $crawler->text());
        $this->assertSame(
            ['Date', 'Activity', 'Time', 'Pace', 'HR', 'Elevation', 'Weather'],
            $crawler->filter('table.data-table thead th')->each(static fn (Crawler $cell): string => $cell->text()),
        );
        $this->assertSame(
            ['4:11/km', '5:01/km'],
            $crawler->filter('table.data-table tbody tr td:nth-child(4)')->each(static fn (Crawler $cell): string => $cell->text()),
        );
    }

    public function testRenderWithDescent(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('snowboard'))
                ->withSportType(SportType::SNOWBOARD)
                ->withDescent(Meter::from(3049))
                ->build(),
            rawData: [],
        ));
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withName('Ski week')
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('snowboard')]))
            ->build());

        $crawler = $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.md\\:grid-cols-5'));
        $this->assertStringContainsString('Descent', $crawler->text());
        $this->assertMatchesRegularExpression('/Descent 3\s049 m/u', $crawler->text());
    }

    public function testItRendersNoMapWithoutRealWorldRoutes(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('9756441741')]))
            ->build());

        $this->client->request('GET', '/collections/activityCollection-1');

        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('data-leaflet', (string) $this->client->getResponse()->getContent());
    }

    public function testItReturnsNotFound(): void
    {
        $this->client->request('GET', '/collections/activityCollection-1');
        $this->assertResponseStatusCodeSame(404);

        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('deleted')]))
            ->build());

        $this->client->request('GET', '/collections/activityCollection-1');
        $this->assertResponseStatusCodeSame(404);
    }
}
