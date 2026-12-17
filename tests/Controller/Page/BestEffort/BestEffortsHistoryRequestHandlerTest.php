<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\BestEffort;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\BestEffort\ActivityBestEffortRepository;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\Measurement\Length\ConvertableToMeter;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\BestEffort\ActivityBestEffortBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;
use PHPUnit\Framework\Attributes\TestWith;

class BestEffortsHistoryRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-race'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-01 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-race'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1500)
                ->build()
        );

        $this->client->request('GET', '/best-efforts/Ride/10000');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        $this->assertStringEndsWith(
            'best-efforts.Ride.10000',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activities',
        );
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderFilteredOnWorkoutType(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-race'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-01 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-race'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1500)
                ->build()
        );
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-workout'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-02 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->withWorkoutType(WorkoutType::WORKOUT)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('ride-workout'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1400)
                ->build()
        );

        $crawler = $this->client->request('GET', '/best-efforts/Ride/10000?workoutType=race');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'best-efforts.Ride.10000.race',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertStringContainsString('Workout type: Race', $crawler->filter('.filter-dropdown button')->text());
        $this->assertSame('Race', $crawler->filter('.filter-dropdown a.text-primary')->text());
        $this->assertSame(
            '/best-efforts/Ride/10000?workoutType=race',
            $crawler->filter('ul.tabs--menu-item a.active')->attr('href'),
        );
        $this->assertCount(1, $crawler->filter('ol a[href="/best-efforts?workoutType=race"]'));
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<span class="font-semibold text-gray-900">25:00</span>', $content);
        $this->assertStringNotContainsString('23:20', $content);
        $this->assertStringNotContainsString('Virtual Rides', $content);
    }

    public function testItRendersEveryRideDistance(): void
    {
        $this->provideFullTestSet();

        $expected = [
            ['5 mi', '00:05'], ['10 km', '00:10'], ['10 mi', '00:10'], ['20 km', '00:20'],
            ['30 km', '00:30'], ['40 km', '00:40'], ['50 km', '00:50'], ['80 km', '01:20'],
            ['50 mi', '00:50'], ['90 km', '01:30'], ['100 km', '01:40'], ['100 mi', '01:40'],
        ];
        $distances = ActivityType::RIDE->getDistancesForBestEffortCalculation();
        $this->assertCount(count($expected), $distances);

        foreach ($distances as $index => $distance) {
            [$label, $bestTime] = $expected[$index];
            $crawler = $this->client->request('GET', sprintf('/best-efforts/Ride/%d', $distance->toMeter()->toInt()));

            $this->assertResponseIsSuccessful();
            $this->assertCount(count($expected), $crawler->filter('ul.tabs--menu-item a'));
            $this->assertSame($label, $crawler->filter('ul.tabs--menu-item a.active')->text());
            $content = (string) $this->client->getResponse()->getContent();
            $this->assertStringContainsString('<span>Best efforts - Cycling - '.$label.'</span>', $content);
            $this->assertStringContainsString('<span class="font-semibold text-gray-900">'.$bestTime.'</span>', $content);
        }
    }

    #[TestWith(['/best-efforts/Snorkeling/10000'])]
    #[TestWith(['/best-efforts/Walk/10000'])]
    #[TestWith(['/best-efforts/Ride/12345'])]
    public function testItDoesNotResolveAnUnknownBestEffort(string $path): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', $path);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testEveryCalculatedDistanceIsAddressable(): void
    {
        foreach (ActivityType::cases() as $activityType) {
            $distancesInMeter = array_map(
                fn (ConvertableToMeter $distance): int => $distance->toMeter()->toInt(),
                $activityType->getDistancesForBestEffortCalculation()
            );

            $this->assertEquals(
                array_unique($distancesInMeter),
                $distancesInMeter,
                sprintf('Two distances of "%s" resolve to the same amount of meter', $activityType->value)
            );
        }
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
