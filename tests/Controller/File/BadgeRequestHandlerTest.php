<?php

declare(strict_types=1);

namespace App\Tests\Controller\File;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\ProvideTestData;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Snapshots\MatchesSnapshots;

class BadgeRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesSnapshots;
    use ProvideTestData;

    public function testRenderDreeveBadge(): void
    {
        $this->provideFullTestSet();

        // An activity name that has to survive both the ellipsing and the escaping.
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::random())
                ->withName('🕍➡️⛱️➡️🚜 Climb Portal: Côte de la Redoute')
                ->withStartDateTime(SerializableDateTime::fromString('2025-05-17'))
                ->build(),
            rawData: []
        ));

        $this->client->request('GET', '/badge/dreeve.svg');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/svg+xml; charset=UTF-8');
        $this->assertResponseHeaderSame('Cache-Control', 'no-store, private');
        $this->assertStringEndsWith(
            'badge.dreeve',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activities, settings.general',
        );
        $this->assertMatchesXmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderDarkDreeveBadge(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/badge/dreeve.svg?theme=dark');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'badge.dreeve.dark',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertMatchesXmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderDarkPersonalBestBadge(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/badge/pb/ride.svg?theme=dark');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'badge.pb.ride.dark',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertMatchesXmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderPersonalBestBadge(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/badge/pb/ride.svg');

        $this->assertResponseIsSuccessful();
        $this->assertMatchesXmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderPersonalBestBadgeForVirtualRide(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/badge/pb/virtualride.svg');

        $this->assertResponseIsSuccessful();
        $this->assertMatchesXmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    #[TestWith(['/badge/pb/walk.svg'])]
    #[TestWith(['/badge/pb/unicycling.svg'])]
    #[TestWith(['/badge/unknown.svg'])]
    #[TestWith(['/badge/zwift.svg'])]
    public function testItDoesNotServeAnUnknownBadge(string $path): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', $path);

        $this->assertResponseStatusCodeSame(404);
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
