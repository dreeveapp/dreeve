<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Logs;

use App\Domain\Import\ImportMode;
use App\Infrastructure\Exception\EntityNotFound;
use App\Tests\Controller\Admin\AdminWebTestCase;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DomCrawler\Crawler;

class LogsRequestHandlerTest extends AdminWebTestCase
{
    public function testItRedirectsToTheErrorsChannel(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/logs');

        $this->assertResponseRedirects('/admin/logs/errors');
    }

    public function testItShowsTheNewestDayOfAChannel(): void
    {
        /** @var FilesystemOperator $fileStorage */
        $fileStorage = static::getContainer()->get('file.storage');
        $fileStorage->write('logs/errors-2026-11-07.log', 'older error');
        $fileStorage->write('logs/errors-2026-11-08.log', '[2026-11-08] app.ERROR: <info>newest</info> error');
        $fileStorage->write('logs/daemon-2026-11-09.log', 'daemon line');
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/logs/errors');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Application errors', $crawler->filter('h3')->text());
        $days = $crawler->filter('ul.tabs a');
        $this->assertSame(['08-11-26', '07-11-26'], $days->each(static fn (Crawler $day): string => $day->text()));
        $this->assertSame('/admin/logs/errors/2026-11-08', $days->eq(0)->attr('href'));
        $this->assertSame('/admin/logs/errors/2026-11-07', $days->eq(1)->attr('href'));
        $this->assertCount(1, $crawler->filter('ul.tabs a.active[aria-selected="true"][href="/admin/logs/errors/2026-11-08"]'));
        $this->assertStringContainsString('errors-2026-11-08.log', $crawler->filter('.font-mono.text-\[11px\]')->text());
        $this->assertSame('/admin/logs/errors/2026-11-08/download', $crawler->filter('a[title="Download log file"]')->attr('href'));
        $this->assertSame('[2026-11-08] app.ERROR: <info>newest</info> error', $crawler->filter('pre')->text());
        $this->assertCount(0, $crawler->filter('.alert--warning'));
    }

    public function testItShowsTheGivenDayOfAChannel(): void
    {
        /** @var FilesystemOperator $fileStorage */
        $fileStorage = static::getContainer()->get('file.storage');
        $fileStorage->write('logs/errors-2026-11-07.log', 'older error');
        $fileStorage->write('logs/errors-2026-11-08.log', 'newest error');
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/logs/errors/2026-11-07');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('ul.tabs a[aria-selected="true"][href="/admin/logs/errors/2026-11-07"]'));
        $this->assertSame('older error', $crawler->filter('pre')->text());
        $this->assertCount(1, $crawler->filter('#drawer-navigation a[title="Logs"][aria-selected="true"]'));
        $this->assertCount(6, $crawler->filter('nav.contextual-panel a'));
        $activeChannel = $crawler->filter('nav.contextual-panel a[aria-selected="true"]');
        $this->assertCount(1, $activeChannel);
        $this->assertSame('/admin/logs/errors', $activeChannel->attr('href'));
        $this->assertSame('Application errors', $activeChannel->text());
        $this->assertCount(1, $crawler->filter('main.md\:ml-76'));
    }

    public function testItHidesTheStravaChannelsInFileImportMode(): void
    {
        $this->withImportMode(ImportMode::FILES);
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/logs/errors');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['Application errors', 'Daemon', 'CLI output', 'Login attempts'],
            $crawler->filter('nav.contextual-panel a')->each(static fn (Crawler $channel): string => $channel->text()),
        );
    }

    public function testItCannotShowAStravaChannelInFileImportMode(): void
    {
        $this->withImportMode(ImportMode::FILES);
        static::getContainer()->get('file.storage')->write('logs/strava-api-2026-11-08.log', 'strava');
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/logs/strava-api');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testItShowsTheEmptyStateWhenAChannelHasNoLogs(): void
    {
        static::getContainer()->get('file.storage')->write('logs/errors-2026-11-08.log', 'error');
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/logs/webhooks');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Strava webhooks', $crawler->filter('h3')->text());
        $this->assertStringContainsString('No logs yet.', $crawler->filter('main')->text());
        $this->assertCount(0, $crawler->filter('pre'));
        $this->assertCount(0, $crawler->filter('ul.tabs'));
    }

    public function testItShowsOnlyTheTailOfALargeLogFile(): void
    {
        static::getContainer()->get('file.storage')->write(
            'logs/console-output-2026-11-08.log',
            str_repeat('a', 1024).str_repeat('b', 512 * 1024),
        );
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/logs/console-output');

        $this->assertResponseIsSuccessful();
        $this->assertSame(str_repeat('b', 512 * 1024), $crawler->filter('pre')->text());
        $this->assertSame('Warning Only the last 512 KB of this log file is shown.', $crawler->filter('.alert--warning')->text());
    }

    public function testItCannotShowADayThatDoesNotExist(): void
    {
        $this->client->loginUser($this->adminUser());
        $this->client->catchExceptions(false);

        $this->expectExceptionObject(new EntityNotFound('Log file "errors-2026-11-07.log" not found'));
        $this->client->request('GET', '/admin/logs/errors/2026-11-07');
    }

    public function testItCannotShowAChannelThatDoesNotExist(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/logs/unknown');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextContains('h1', '404');
    }
}
