<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api\Internal\Segment;

use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Segment\SegmentRepository;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\Name;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Segment\SegmentBuilder;
use App\Tests\ProvideTestData;
use Spatie\Snapshots\MatchesSnapshots;

class SegmentDataTableRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/api/internal/segments/data-table');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertStringEndsWith(
            'segments.data-table',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, segments',
        );
        $this->assertResponseHeaderSame('Cache-Control', 'no-cache, private');
        $etag = (string) $this->client->getResponse()->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertMatchesJsonSnapshot((string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/internal/segments/data-table', server: ['HTTP_IF_NONE_MATCH' => $etag]);

        $this->assertResponseStatusCodeSame(304);
        $this->assertSame('', $this->client->getResponse()->getContent());
    }

    public function testRenderEscapesSegmentNames(): void
    {
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()->build(),
            rawData: [],
        ));
        $this->getContainer()->get(SegmentRepository::class)->add(
            SegmentBuilder::fromDefaults()
                ->withName(Name::fromString('<img src=x onerror=alert(1)>'))
                ->build()
        );

        $this->client->request('GET', '/api/internal/segments/data-table');

        $this->assertResponseIsSuccessful();
        $markup = Json::decode((string) $this->client->getResponse()->getContent())[0]['markup'];
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $markup);
        $this->assertStringNotContainsString('<img', $markup);
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
