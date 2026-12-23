<?php

declare(strict_types=1);

namespace App\Tests\Controller\Strava;

use App\Controller\Strava\StravaOAuthRequestHandler;
use App\Domain\Import\ImportMode;
use App\Domain\Strava\InsufficientStravaAccessTokenScopes;
use App\Domain\Strava\InvalidStravaAccessToken;
use App\Domain\Strava\Strava;
use App\Domain\Strava\StravaApplicationIsInactive;
use App\Domain\Strava\StravaClientId;
use App\Domain\Strava\StravaClientSecret;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;
use App\Tests\MatchesVersionlessSnapshots;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class StravaOAuthRequestHandlerTest extends ContainerTestCase
{
    use MatchesVersionlessSnapshots;

    private StravaOAuthRequestHandler $stravaOAuthRequestHandler;
    private Strava&MockObject $strava;
    private MockHttpClient $httpClient;

    public function testHandleWithValidRefreshToken(): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken');

        $response = $this->stravaOAuthRequestHandler->handle(new Request(query: ['code' => 'the-code']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/', $response->getTargetUrl());
        $this->assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        $this->assertSame(0, $this->httpClient->getRequestsCount());
    }

    public function testHandleWithCode(): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken')
            ->willThrowException(new InvalidStravaAccessToken());

        $tokenResponse = new MockResponse(Json::encode(['refresh_token' => 'the-token']));
        $this->httpClient->setResponseFactory([$tokenResponse]);

        $this->assertMatchesHtmlSnapshot((string) $this->stravaOAuthRequestHandler->handle(new Request(query: ['code' => 'the-code']))->getContent());
        $this->assertSame(
            [
                'POST',
                'https://www.strava.com/oauth/token',
                'grant_type=authorization_code&client_id=client&client_secret=secret&code=the-code',
                30.0,
            ],
            [
                $tokenResponse->getRequestMethod(),
                $tokenResponse->getRequestUrl(),
                $tokenResponse->getRequestOptions()['body'],
                $tokenResponse->getRequestOptions()['max_duration'],
            ],
        );
    }

    public function testHandleWithCodeButAnError(): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken')
            ->willThrowException(new InvalidStravaAccessToken());

        $this->httpClient->setResponseFactory([
            new MockResponse(Json::encode(['error' => 'The error']), ['http_code' => 404]),
        ]);

        $page = new Crawler((string) $this->stravaOAuthRequestHandler->handle(new Request(query: ['code' => 'the-code']))->getContent());

        $this->assertSame('Connect your Strava account', $page->filter('h2')->text());
        $this->assertSame('{"error":"The error"}', $page->filter('.text-red-800')->text());
    }

    public function testHandleItShouldStartAuthorization(): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken')
            ->willThrowException(new InvalidStravaAccessToken());

        $this->assertMatchesHtmlSnapshot((string) $this->stravaOAuthRequestHandler->handle(new Request())->getContent());
        $this->assertSame(0, $this->httpClient->getRequestsCount());
    }

    public function testHandleWhenTheAccessTokenHasInsufficientScopes(): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken')
            ->willThrowException(new InsufficientStravaAccessTokenScopes());

        $page = new Crawler((string) $this->stravaOAuthRequestHandler->handle(new Request())->getContent());

        $this->assertSame('Your refresh token is missing a scope', $page->filter('h2')->text());
        $this->assertCount(0, $page->filter('.text-red-800'));
        $this->assertSame(0, $this->httpClient->getRequestsCount());
    }

    #[DataProvider('provideVerificationErrors')]
    public function testHandleWhenTheAccessTokenCannotBeVerified(\Throwable $exception, string $expectedError): void
    {
        $this->strava
            ->expects($this->once())
            ->method('verifyAccessToken')
            ->willThrowException($exception);

        $page = new Crawler((string) $this->stravaOAuthRequestHandler->handle(new Request())->getContent());

        $this->assertSame('Hmmm, something went wrong', $page->filter('h2')->text());
        $this->assertSame($expectedError, $page->filter('.text-red-800')->text());
        $this->assertSame(0, $this->httpClient->getRequestsCount());
    }

    /**
     * @return iterable<string, array{\Throwable, string}>
     */
    public static function provideVerificationErrors(): iterable
    {
        yield 'inactive application' => [
            StravaApplicationIsInactive::create(),
            'Your Strava API application is inactive, so Dreeve can no longer access the Strava API. Reactivate it on https://www.strava.com/settings/api, or switch to IMPORT_MODE=files',
        ];
        yield 'random error' => [new \RuntimeException('OH NOWZ'), 'OH NOWZ'];
    }

    public function testHandleItShouldWhenImportModeIsFiles(): void
    {
        $stravaOAuthRequestHandler = new StravaOAuthRequestHandler(
            StravaClientId::fromString('client'),
            StravaClientSecret::fromString('secret'),
            $this->strava,
            $this->httpClient,
            ImportMode::FILES,
            $this->getContainer()->get(Environment::class),
        );

        $this->strava
            ->expects($this->never())
            ->method('verifyAccessToken');

        $page = new Crawler((string) $stravaOAuthRequestHandler->handle(new Request())->getContent());

        $this->assertSame('Strava authorization is not needed here', $page->filter('h2')->text());
        $this->assertSame(0, $this->httpClient->getRequestsCount());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->stravaOAuthRequestHandler = new StravaOAuthRequestHandler(
            StravaClientId::fromString('client'),
            StravaClientSecret::fromString('secret'),
            $this->strava = $this->createMock(Strava::class),
            $this->httpClient = new MockHttpClient(),
            ImportMode::STRAVA_API,
            $this->getContainer()->get(Environment::class),
        );
    }
}
