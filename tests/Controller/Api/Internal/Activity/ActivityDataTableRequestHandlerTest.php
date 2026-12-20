<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api\Internal\Activity;

use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Route\RouteGeography;
use App\Infrastructure\Serialization\Json;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\ProvideTestData;
use Spatie\Snapshots\MatchesSnapshots;

class ActivityDataTableRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/api/internal/activities/data-table');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertStringEndsWith(
            'activities.data-table',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activities, gear, settings.athleteWeight',
        );
        $this->assertResponseHeaderSame('Cache-Control', 'no-cache, private');
        $etag = (string) $this->client->getResponse()->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertMatchesJsonSnapshot((string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/internal/activities/data-table', server: ['HTTP_IF_NONE_MATCH' => $etag]);

        $this->assertResponseStatusCodeSame(304);
        $this->assertSame('', $this->client->getResponse()->getContent());
    }

    public function testRenderEscapesActivityNames(): void
    {
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withName('<img src=x onerror=alert(1)>')
                ->withRouteGeography(RouteGeography::create(['city' => '<img src=y>']))
                ->build(),
            rawData: [],
        ));

        $this->client->request('GET', '/api/internal/activities/data-table');

        $this->assertResponseIsSuccessful();
        $markup = Json::decode((string) $this->client->getResponse()->getContent())[0]['markup'];
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $markup);
        $this->assertStringContainsString('&lt;img src=y&gt;', $markup);
        $this->assertStringNotContainsString('<img', $markup);
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
