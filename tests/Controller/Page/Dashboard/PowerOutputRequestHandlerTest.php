<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\Dashboard;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\Metric\ActivityStreamMetric;
use App\Domain\Activity\Stream\Metric\ActivityStreamMetricRepository;
use App\Domain\Activity\Stream\Metric\ActivityStreamMetricType;
use App\Domain\Activity\Stream\StreamType;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;
use Symfony\Component\DomCrawler\Crawler;

class PowerOutputRequestHandlerTest extends AdminWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/dashboard/power-output');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activities, settings.athleteWeight',
        );
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderWithMultipleActivityTypes(): void
    {
        $this->provideFullTestSet();

        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('9756441742'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-10 10:00:00'))
                ->withSportType(SportType::RUN)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityStreamMetricRepository::class)->add(ActivityStreamMetric::create(
            activityId: ActivityId::fromUnprefixed('9756441742'),
            streamType: StreamType::WATTS,
            metricType: ActivityStreamMetricType::BEST_AVERAGES,
            data: Json::decode('{"1":390,"5":361,"10":344,"15":333,"30":316,"45":305,"60":298,"120":284,"180":277,"240":272,"300":268,"390":263,"480":259,"720":251,"960":246,"1200":242,"1800":234,"2400":229,"3000":225,"3600":221}'),
        ));

        $crawler = $this->client->request('GET', '/dashboard/power-output');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['Cycling', 'Running'],
            $crawler->filter('#powerOutputDetailsActivityTypeTab a')->each(fn (Crawler $tab): string => trim($tab->text())),
        );
        $this->assertCount(1, $crawler->filter('#powerOutputDetailsRun'));
    }

    public function testRenderForAnActivityPredatingTheAthleteWeightHistory(): void
    {
        $activityId = ActivityId::fromUnprefixed('9756441743');
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withSportType(SportType::RIDE)
                ->withStartDateTime(SerializableDateTime::fromString('2019-01-01 10:00:00'))
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityStreamMetricRepository::class)->add(ActivityStreamMetric::create(
            activityId: $activityId,
            streamType: StreamType::WATTS,
            metricType: ActivityStreamMetricType::BEST_AVERAGES,
            data: [5 => 900, 60 => 500, 3600 => 250],
        ));

        $crawler = $this->client->request('GET', '/dashboard/power-output');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            [
                ['All time', '-', '-', '900w', '-', '-', '-', '500w', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '250w', '-'],
                ['2019', '-', '-', '900w', '-', '-', '-', '500w', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '250w', '-'],
            ],
            $crawler->filter('table:contains("Best 1h") tbody tr')->each(
                fn (Crawler $row): array => $row->filter('td')->each(fn (Crawler $cell): string => $cell->text()),
            ),
        );
    }
}
