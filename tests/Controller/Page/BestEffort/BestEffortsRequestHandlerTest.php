<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\BestEffort;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\BestEffort\ActivityBestEffortRepository;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\BestEffort\ActivityBestEffortBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;
use PHPUnit\Framework\Attributes\DataProvider;

class BestEffortsRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-01 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1500)
                ->build()
        );

        $this->client->request('GET', '/best-efforts');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        $this->assertStringEndsWith(
            'best-efforts',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderFilteredOnWorkoutType(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-01 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-2'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-02 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::LONG_RUN)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1500)
                ->build()
        );
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-2'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1400)
                ->build()
        );

        $crawler = $this->client->request('GET', '/best-efforts?workoutType=race');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'best-efforts.race',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertStringContainsString('Workout type: Race', $crawler->filter('.filter-dropdown button')->text());
        $this->assertSame('Race', $crawler->filter('.filter-dropdown a.text-primary')->text());
        $this->assertCount(0, $crawler->filter('#bestEffortsRide'));
        $this->assertCount(0, $crawler->filter('#bestEffortsActivityTypeTab'));
        $this->assertCount(1, $crawler->filter('#bestEffortsRun'));
        $this->assertCount(0, $crawler->filter('#bestEffortsRun a[href^="/best-efforts/Run/"]:not([href$="?workoutType=race"])'));
        $this->assertGreaterThan(0, $crawler->filter('#bestEffortsRun a[href="/best-efforts/Run/5000?workoutType=race"]')->count());
        $this->assertSame('25:00', $crawler->filter('#bestEffortsRun section span.text-xl')->first()->text());
        $this->assertStringNotContainsString('23:20', (string) $this->client->getResponse()->getContent());
    }

    #[DataProvider('provideIgnoredWorkoutTypes')]
    public function testItShouldIgnoreAnUnknownOrUnavailableWorkoutType(string $workoutType): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-01 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-2'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-02 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::LONG_RUN)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-1'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1500)
                ->build()
        );
        $this->getContainer()->get(ActivityBestEffortRepository::class)->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('run-2'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1400)
                ->build()
        );

        $this->client->request('GET', '/best-efforts?workoutType='.$workoutType);

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'best-efforts',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIgnoredWorkoutTypes(): iterable
    {
        yield 'unknown' => ['junk'];
        yield 'unavailable' => ['workout'];
    }

    public function testItShouldExpireAtMidnight(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/best-efforts');
        $this->assertResponseHeaderSame('X-Dreeve-Cache-TTL', '27896');
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
