<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Logs;

use App\Domain\Import\ImportMode;
use App\Infrastructure\Exception\EntityNotFound;
use App\Tests\Controller\Admin\AdminWebTestCase;

class DownloadLogRequestHandlerTest extends AdminWebTestCase
{
    public function testItDownloadsTheFullLogFile(): void
    {
        $content = str_repeat('a', 1024).str_repeat('b', 512 * 1024);
        static::getContainer()->get('file.storage')->write('logs/console-output-2026-11-08.log', $content);
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/logs/console-output/2026-11-08/download');

        $this->assertResponseIsSuccessful();
        $this->assertSame($content, $this->client->getInternalResponse()->getContent());
        $this->assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertResponseHeaderSame('Content-Length', (string) strlen($content));
        $this->assertResponseHeaderSame('Content-Disposition', 'attachment; filename=console-output-2026-11-08.log');
    }

    public function testItCannotDownloadADayThatDoesNotExist(): void
    {
        $this->client->loginUser($this->adminUser());
        $this->client->catchExceptions(false);

        $this->expectExceptionObject(new EntityNotFound('Log file "errors-2026-11-07.log" not found'));
        $this->client->request('GET', '/admin/logs/errors/2026-11-07/download');
    }

    public function testItCannotDownloadAStravaLogInFileImportMode(): void
    {
        $this->withImportMode(ImportMode::FILES);
        static::getContainer()->get('file.storage')->write('logs/strava-api-2026-11-08.log', 'strava');
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/logs/strava-api/2026-11-08/download');

        $this->assertResponseStatusCodeSame(404);
    }
}
