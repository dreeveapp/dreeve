<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api\Internal\Release;

use App\Application\AppVersion;
use App\Controller\Api\Internal\Release\LatestReleaseRequestHandler;
use App\Domain\Integration\GitHub\GitHub;
use App\Infrastructure\Cache\CacheableRenderer;
use App\Infrastructure\Config\ManagedMode;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LatestReleaseRequestHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $client = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => match ($url) {
                'https://api.github.com/repos/dreeveapp/dreeve/releases/latest' => new MockResponse(Json::encode(['name' => 'v999.0.0'])),
                'https://api.github.com/repos/dreeveapp/dreeve/actions/runs?event=push&status=completed&conclusion=success&exclude_pull_requests=true&branch=v999.0.0' => new MockResponse(Json::encode(['workflow_runs' => [
                    ['path' => '.github/workflows/ci.yml'],
                    ['path' => '.github/workflows/docker-image.yml'],
                ]])),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('0'),
        );

        $response = $handler->handle();
        $this->assertEquals(['latestVersion' => 'v999.0.0', 'updateAvailable' => true], Json::decode((string) $response->getContent()));
        $this->assertSame('MISS', $response->headers->get('X-Dreeve-Cache'));
        $this->assertSame('21600', $response->headers->get('X-Dreeve-Cache-TTL'));
        $this->assertSame('max-age=21600, private', $response->headers->get('Cache-Control'));

        $response = $handler->handle();
        $this->assertEquals(['latestVersion' => 'v999.0.0', 'updateAvailable' => true], Json::decode((string) $response->getContent()));
        $this->assertSame('HIT', $response->headers->get('X-Dreeve-Cache'));
    }

    public function testHandleWhenRunningTheLatestRelease(): void
    {
        $client = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => match ([$method, $url]) {
                ['GET', 'https://api.github.com/repos/dreeveapp/dreeve/releases/latest'] => new MockResponse(Json::encode(['name' => AppVersion::getSemanticVersion()])),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('0'),
        );

        $this->assertEquals(['latestVersion' => AppVersion::getSemanticVersion(), 'updateAvailable' => false], Json::decode((string) $handler->handle()->getContent()));
    }

    public function testHandleWhenTheDockerImageIsNotPublishedYet(): void
    {
        $client = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => match (strtok($url, '?')) {
                'https://api.github.com/repos/dreeveapp/dreeve/releases/latest' => new MockResponse(Json::encode(['name' => 'v999.0.0'])),
                'https://api.github.com/repos/dreeveapp/dreeve/actions/runs' => new MockResponse(Json::encode(['workflow_runs' => [
                    ['path' => '.github/workflows/ci.yml'],
                ]])),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('0'),
        );

        $this->assertEquals(['latestVersion' => 'v999.0.0', 'updateAvailable' => false], Json::decode((string) $handler->handle()->getContent()));
    }

    public function testHandleWhenWorkflowRunsCannotBeFetched(): void
    {
        $client = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => match (strtok($url, '?')) {
                'https://api.github.com/repos/dreeveapp/dreeve/releases/latest' => new MockResponse(Json::encode(['name' => 'v999.0.0'])),
                'https://api.github.com/repos/dreeveapp/dreeve/actions/runs' => new MockResponse(info: ['error' => 'Connection timed out']),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('0'),
        );

        $this->assertEquals(['latestVersion' => 'v999.0.0', 'updateAvailable' => false], Json::decode((string) $handler->handle()->getContent()));
    }

    public function testHandleWhenGitHubIsUnreachable(): void
    {
        $client = new MockHttpClient(
            responseFactory: new MockResponse(info: ['error' => 'Connection timed out']),
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('0'),
        );

        $this->assertEquals(['latestVersion' => null, 'updateAvailable' => false], Json::decode((string) $handler->handle()->getContent()));
    }

    public function testHandleOnAManagedInstance(): void
    {
        $client = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $handler = new LatestReleaseRequestHandler(
            new GitHub($client),
            $this->getContainer()->get(CacheableRenderer::class),
            ManagedMode::fromString('1'),
        );

        $this->assertEquals(['latestVersion' => null, 'updateAvailable' => false], Json::decode((string) $handler->handle()->getContent()));
    }
}
