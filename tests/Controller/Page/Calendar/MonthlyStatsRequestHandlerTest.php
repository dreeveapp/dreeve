<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\Calendar;

use App\Controller\Page\Calendar\MonthlyStatsRequestHandler;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class MonthlyStatsRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();

        $this->client->request('GET', '/monthly-stats');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        $this->assertStringEndsWith(
            'monthly-stats',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, '.RootCacheTag::ACTIVITIES->toTagString(),
        );
        $this->assertMatchesHtmlSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testRenderWithoutActivities(): void
    {
        $this->getContainer()->get(RequestStack::class)->push(new Request(attributes: ['_route' => 'monthly_stats']));
        $page = new Crawler((string) $this->getContainer()->get(MonthlyStatsRequestHandler::class)->handle()->getContent());

        $this->assertCount(0, $page->filter('details'));
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }
}
