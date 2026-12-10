<?php

declare(strict_types=1);

namespace App\Tests\Domain\Strava;

use App\Application\Import\StravaImport\ImportChallenges\ImportChallengesCommandHandler;
use App\Domain\Activity\ActivityId;
use App\Domain\Gear\GearId;
use App\Domain\Segment\SegmentId;
use App\Domain\Strava\InsufficientStravaAccessTokenScopes;
use App\Domain\Strava\InvalidStravaAccessToken;
use App\Domain\Strava\RateLimit\StravaRateLimitHasBeenReached;
use App\Domain\Strava\Strava;
use App\Domain\Strava\StravaApiRequestFailed;
use App\Domain\Strava\StravaApplicationIsInactive;
use App\Domain\Strava\StravaClientId;
use App\Domain\Strava\StravaClientSecret;
use App\Domain\Strava\StravaRefreshToken;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\Url;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use App\Tests\SpyOutput;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class StravaTest extends TestCase
{
    use MatchesSnapshots;

    private const string TOKEN_REQUEST_BODY = 'client_id=clientId&client_secret=clientSecret&grant_type=refresh_token&refresh_token=refreshToken';

    /**
     * @var MockObject&FilesystemOperator
     */
    private MockObject $filesystemOperator;
    private PausedClock $clock;
    /**
     * @var MockObject&LoggerInterface
     */
    private MockObject $logger;

    public function testGetAccessToken(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $tokenResponse = new MockResponse(Json::encode(['access_token' => 'theAccessToken']));
        $strava = new Strava(
            httpClient: new MockHttpClient([$tokenResponse]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->assertSame('theAccessToken', $strava->getAccessToken());
        $this->assertSame('theAccessToken', $strava->getAccessToken());
        $this->assertSame(
            ['POST', 'https://www.strava.com/oauth/token', self::TOKEN_REQUEST_BODY, 30.0],
            [$tokenResponse->getRequestMethod(), $tokenResponse->getRequestUrl(), $tokenResponse->getRequestOptions()['body'], $tokenResponse->getRequestOptions()['max_duration']],
        );
    }

    public function testVerifyAccessToken(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $tokenResponse = new MockResponse(Json::encode(['access_token' => 'theAccessToken']));
        $activitiesResponse = new MockResponse(Json::encode([]));
        $strava = new Strava(
            httpClient: new MockHttpClient([$tokenResponse, $activitiesResponse]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $strava->verifyAccessToken();

        $this->assertSame(
            [
                ['POST', 'https://www.strava.com/oauth/token', self::TOKEN_REQUEST_BODY],
                ['GET', 'https://www.strava.com/api/v3/athlete/activities?per_page=1', ['Authorization: Bearer theAccessToken']],
            ],
            [
                [$tokenResponse->getRequestMethod(), $tokenResponse->getRequestUrl(), $tokenResponse->getRequestOptions()['body']],
                [$activitiesResponse->getRequestMethod(), $activitiesResponse->getRequestUrl(), $activitiesResponse->getRequestOptions()['normalized_headers']['authorization']],
            ],
        );
    }

    public function testVerifyAccessTokenWhenTheTokenIsInvalid(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['message' => 'Bad Request']), ['http_code' => 400]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->expectExceptionObject(new InvalidStravaAccessToken('{"message":"Bad Request"}'));

        $strava->verifyAccessToken();
    }

    public function testVerifyAccessTokenWhenTheTokenHasInsufficientScopes(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['error' => 'The error']), ['http_code' => 401]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->expectExceptionObject(new InsufficientStravaAccessTokenScopes());

        $strava->verifyAccessToken();
    }

    public function testVerifyAccessTokenWhenTheApplicationIsInactive(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['message' => 'Forbidden', 'errors' => [['resource' => 'Application', 'field' => 'Status', 'code' => 'Inactive']]]), ['http_code' => 403]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->expectExceptionObject(StravaApplicationIsInactive::create());

        $strava->verifyAccessToken();
    }

    public function testVerifyAccessTokenWhenAnotherForbiddenErrorIsThrown(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['message' => 'Forbidden']), ['http_code' => 403]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->verifyAccessToken();
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['{"message":"Forbidden"}', 403], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    public function testVerifyAccessTokenWhenATransportErrorIsThrown(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('log');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(info: ['error' => 'Oh no']),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->verifyAccessToken();
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['Oh no', null], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    public function testGetWhenUnexpectedError(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['error' => 'The error']), ['http_code' => 500]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->getAthlete();
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['{"error":"The error"}', 500], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    public function testGetWhenUnexpectedErrorWithoutBody(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse('', ['http_code' => 500]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->getAthlete();
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['HTTP 500 returned for "https://www.strava.com/api/v3/athlete".', 500], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    public function testGetWhenTooManyRequestsButNoRateLimits(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['error' => 'The error']), ['http_code' => 429]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->getAthlete();
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['{"error":"The error"}', 429], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    public function testGetWhenTooManyRequestsDailyRateLimitExceeded(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['error' => 'The error']), [
                    'http_code' => 429,
                    'response_headers' => ['x-ratelimit-limit' => '200,2000', 'x-ratelimit-usage' => '1,2', 'x-readratelimit-limit' => '100,1000', 'x-readratelimit-usage' => '99,1001'],
                ]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->expectExceptionObject(StravaRateLimitHasBeenReached::dailyReadLimit());

        $strava->getAthlete();
    }

    public function testGetWhenTooManyRequestsFifteenMinuteRateLimitExceeded(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['error' => 'The error']), [
                    'http_code' => 429,
                    'response_headers' => ['x-ratelimit-limit' => '200,2000', 'x-ratelimit-usage' => '1,2', 'x-readratelimit-limit' => '100,1000', 'x-readratelimit-usage' => '101,998'],
                ]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->expectExceptionObject(StravaRateLimitHasBeenReached::fifteenMinuteReadLimit(3));

        $strava->getAthlete();
    }

    public function testGetFifteenRateLimitIsAboutToBeHit(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->exactly(2))
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse(Json::encode(['access_token' => 'theAccessToken'])),
                new MockResponse(Json::encode(['weight' => 68, 'id' => 10]), [
                    'response_headers' => ['x-ratelimit-limit' => '200,2000', 'x-ratelimit-usage' => '1,2', 'x-readratelimit-limit' => '100,1000', 'x-readratelimit-usage' => '99,98'],
                ]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $spyOutput = new SpyOutput();
        $strava->setConsoleOutput($spyOutput);
        $strava->getAthlete();

        $this->assertSame(
            '<comment>Whoa there! We are about to hit Strava’s 15-minute API rate limit. Taking a short 3-minute breather before getting back on track. Please be patient</comment>',
            (string) $spyOutput,
        );

        $this->assertEquals(
            SerializableDateTime::fromString('2025-11-02 12:46:20'),
            $this->clock->now(),
        );
    }

    public function testGetAthlete(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->exactly(2))
            ->method('info');

        $tokenResponse = new MockResponse(Json::encode(['access_token' => 'theAccessToken']));
        $athleteResponse = new MockResponse(Json::encode(['weight' => 68, 'id' => 10]), [
            'response_headers' => ['x-ratelimit-limit' => '200,2000', 'x-ratelimit-usage' => '1,2', 'x-readratelimit-limit' => '100,1000', 'x-readratelimit-usage' => '0,0'],
        ]);
        $strava = new Strava(
            httpClient: new MockHttpClient([$tokenResponse, $athleteResponse]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->assertSame(['weight' => 68, 'id' => 10], $strava->getAthlete());
        $this->assertSame(
            [
                ['POST', 'https://www.strava.com/oauth/token', self::TOKEN_REQUEST_BODY],
                ['GET', 'https://www.strava.com/api/v3/athlete', ['Authorization: Bearer theAccessToken']],
            ],
            [
                [$tokenResponse->getRequestMethod(), $tokenResponse->getRequestUrl(), $tokenResponse->getRequestOptions()['body']],
                [$athleteResponse->getRequestMethod(), $athleteResponse->getRequestUrl(), $athleteResponse->getRequestOptions()['normalized_headers']['authorization']],
            ],
        );

        $rateLimit = $strava->getRateLimit();
        $this->assertSame(
            [1, 200, 0, 100, 2, 2000, 0, 1000],
            [
                $rateLimit?->getFifteenMinRateUsage(),
                $rateLimit?->getFifteenMinRateLimit(),
                $rateLimit?->getFifteenMinReadRateUsage(),
                $rateLimit?->getFifteenMinReadRateLimit(),
                $rateLimit?->getDailyRateUsage(),
                $rateLimit?->getDailyRateLimit(),
                $rateLimit?->getDailyReadRateUsage(),
                $rateLimit?->getDailyReadRateLimit(),
            ],
        );
        $this->assertEquals(
            SerializableDateTime::fromString('2025-11-02 12:43:20'),
            $this->clock->now(),
        );
    }

    /**
     * @param \Closure(Strava): mixed $makeApiCall
     */
    #[DataProvider('provideApiEndpointCalls')]
    public function testGetApiEndpoint(\Closure $makeApiCall, string $expectedUrl): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->exactly(2))
            ->method('info');

        $tokenResponse = new MockResponse(Json::encode(['access_token' => 'theAccessToken']));
        $apiResponse = new MockResponse(Json::encode([]));
        $strava = new Strava(
            httpClient: new MockHttpClient([$tokenResponse, $apiResponse]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $makeApiCall($strava);

        $this->assertSame(
            [
                ['POST', 'https://www.strava.com/oauth/token', self::TOKEN_REQUEST_BODY],
                ['GET', $expectedUrl, ['Authorization: Bearer theAccessToken']],
            ],
            [
                [$tokenResponse->getRequestMethod(), $tokenResponse->getRequestUrl(), $tokenResponse->getRequestOptions()['body']],
                [$apiResponse->getRequestMethod(), $apiResponse->getRequestUrl(), $apiResponse->getRequestOptions()['normalized_headers']['authorization']],
            ],
        );
    }

    /**
     * @return iterable<string, array{\Closure(Strava): mixed, string}>
     */
    public static function provideApiEndpointCalls(): iterable
    {
        yield 'activities' => [
            static function (Strava $strava): void {
                $strava->getActivities();
                // Test static cache.
                $strava->getActivities();
            },
            'https://www.strava.com/api/v3/athlete/activities?page=1&per_page=200',
        ];

        yield 'activity' => [
            static fn (Strava $strava): array => $strava->getActivity(ActivityId::fromUnprefixed('3')),
            'https://www.strava.com/api/v3/activities/3',
        ];

        yield 'activity streams' => [
            static fn (Strava $strava): array => $strava->getAllActivityStreams(ActivityId::fromUnprefixed('3')),
            'https://www.strava.com/api/v3/activities/3/streams?keys=time%2Cdistance%2Clatlng%2Caltitude%2Cvelocity_smooth%2Cheartrate%2Ccadence%2Cwatts%2Ctemp%2Cmoving%2Cgrade_smooth',
        ];

        yield 'activity photos' => [
            static fn (Strava $strava): array => $strava->getActivityPhotos(ActivityId::fromUnprefixed('3')),
            'https://www.strava.com/api/v3/activities/3/photos?size=5000',
        ];

        yield 'gear' => [
            static fn (Strava $strava): array => $strava->getGear(GearId::fromUnprefixed('3')),
            'https://www.strava.com/api/v3/gear/3',
        ];

        yield 'segment' => [
            static fn (Strava $strava): array => $strava->getSegment(SegmentId::fromUnprefixed('3')),
            'https://www.strava.com/api/v3/segments/3',
        ];
    }

    public function testGetWebhookSubscription(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $response = new MockResponse(Json::encode([['id' => 12345]]));
        $strava = new Strava(
            httpClient: new MockHttpClient([$response]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $strava->getWebhookSubscription();

        $this->assertSame(
            ['GET', 'https://www.strava.com/api/v3/push_subscriptions?client_id=clientId&client_secret=clientSecret'],
            [$response->getRequestMethod(), $response->getRequestUrl()],
        );
    }

    public function testCreateWebhookSubscription(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $response = new MockResponse(Json::encode(['id' => 12345]));
        $strava = new Strava(
            httpClient: new MockHttpClient([$response]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $strava->createWebhookSubscription(
            callbackUrl: Url::fromString('https://example.com/'),
            verifyToken: 'the-token',
        );

        $this->assertSame(
            [
                'POST',
                'https://www.strava.com/api/v3/push_subscriptions',
                'client_id=clientId&client_secret=clientSecret&callback_url=https%3A%2F%2Fexample.com%2F&verify_token=the-token',
            ],
            [$response->getRequestMethod(), $response->getRequestUrl(), $response->getRequestOptions()['body']],
        );
    }

    public function testDeleteWebhookSubscription(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->once())
            ->method('info');

        $response = new MockResponse('', ['http_code' => 204]);
        $strava = new Strava(
            httpClient: new MockHttpClient([$response]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $strava->deleteWebhookSubscription('the-id');

        $this->assertSame(
            ['DELETE', 'https://www.strava.com/api/v3/push_subscriptions/the-id?client_id=clientId&client_secret=clientSecret'],
            [$response->getRequestMethod(), $response->getRequestUrl()],
        );
    }

    public function testGetChallengesOnTrophyCase(): void
    {
        $strava = new Strava(
            httpClient: new MockHttpClient(fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url))),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->filesystemOperator
            ->expects($this->once())
            ->method('fileExists')
            ->willReturn(true);

        $this->filesystemOperator
            ->expects($this->once())
            ->method('read')
            ->with('storage/files/strava-challenge-history.html')
            ->willReturn(file_get_contents(__DIR__.'/trophy-case.html'));

        $this->logger
            ->expects($this->never())
            ->method('info');

        $challenges = $strava->getChallengesOnTrophyCase();
        $this->assertMatchesJsonSnapshot($challenges);
    }

    public function testGetChallengesOnTrophyCaseWhenFileNotFound(): void
    {
        $strava = new Strava(
            httpClient: new MockHttpClient(fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url))),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->filesystemOperator
            ->expects($this->once())
            ->method('fileExists')
            ->willReturn(false);

        $this->filesystemOperator
            ->expects($this->never())
            ->method('read');

        $this->logger
            ->expects($this->never())
            ->method('info');

        $challenges = $strava->getChallengesOnTrophyCase();
        $this->assertEmpty($challenges);
    }

    public function testGetChallengesOnTrophyCaseWithDefaultHtml(): void
    {
        $strava = new Strava(
            httpClient: new MockHttpClient(fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url))),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->filesystemOperator
            ->expects($this->once())
            ->method('fileExists')
            ->willReturn(true);

        $this->filesystemOperator
            ->expects($this->once())
            ->method('read')
            ->with('storage/files/strava-challenge-history.html')
            ->willReturn(ImportChallengesCommandHandler::DEFAULT_STRAVA_CHALLENGE_HISTORY);

        $this->logger
            ->expects($this->never())
            ->method('info');

        $challenges = $strava->getChallengesOnTrophyCase();
        $this->assertEmpty($challenges);
    }

    #[DataProvider('provideInvalidTrophyCaseHtml')]
    public function testGetChallengesOnTrophyCaseItShouldThrow(string $html, string $expectedExceptionMessage): void
    {
        $strava = new Strava(
            httpClient: new MockHttpClient(fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url))),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->filesystemOperator
            ->expects($this->once())
            ->method('fileExists')
            ->willReturn(true);

        $this->filesystemOperator
            ->expects($this->once())
            ->method('read')
            ->with('storage/files/strava-challenge-history.html')
            ->willReturn($html);

        $this->logger
            ->expects($this->never())
            ->method('info');

        $this->expectExceptionObject(new \RuntimeException($expectedExceptionMessage));

        $strava->getChallengesOnTrophyCase();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidTrophyCaseHtml(): iterable
    {
        yield 'empty html' => [
            '',
            'Could not fetch Strava challenges from trophy case',
        ];

        yield 'invalid html' => [
            "<ul class='list-block-grid list-trophies'>YEAHBABY</ul>",
            'Could not fetch Strava challenges from trophy case',
        ];

        yield 'name not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-name.html'),
            'Could not fetch Strava challenge name',
        ];

        yield 'teaser not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-teaser.html'),
            'Could not fetch Strava challenge teaser',
        ];

        yield 'logo not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-logo.html'),
            'Could not fetch Strava challenge logoUrl',
        ];

        yield 'url not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-url.html'),
            'Could not fetch Strava challenge url',
        ];

        yield 'id not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-id.html'),
            'Could not fetch Strava challenge challengeId',
        ];

        yield 'timestamp not found' => [
            (string) file_get_contents(__DIR__.'/trophy-case-without-timestamp.html'),
            'Could not fetch Strava challenge timestamp',
        ];

        yield 'empty timestamp' => [
            (string) file_get_contents(__DIR__.'/trophy-case-with-empty-timestamp.html'),
            'Could not fetch Strava challenge timestamp',
        ];
    }

    public function testDownloadImage(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('info');

        $response = new MockResponse('the-image');
        $strava = new Strava(
            httpClient: new MockHttpClient([$response]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        $this->assertSame('the-image', $strava->downloadImage('https://dgtzuqphqg23d.cloudfront.net/image.jpg'));
        $this->assertSame(
            ['GET', 'https://dgtzuqphqg23d.cloudfront.net/image.jpg'],
            [$response->getRequestMethod(), $response->getRequestUrl()],
        );
    }

    public function testDownloadImageWhenItFails(): void
    {
        $this->filesystemOperator
            ->expects($this->never())
            ->method('fileExists');

        $this->logger
            ->expects($this->never())
            ->method('info');

        $strava = new Strava(
            httpClient: new MockHttpClient([
                new MockResponse('Not Found', ['http_code' => 404]),
            ]),
            stravaClientId: StravaClientId::fromString('clientId'),
            stravaClientSecret: StravaClientSecret::fromString('clientSecret'),
            stravaRefreshToken: StravaRefreshToken::fromString('refreshToken'),
            filesystemOperator: $this->filesystemOperator,
            logger: $this->logger,
            clock: $this->clock,
        );

        try {
            $strava->downloadImage('https://dgtzuqphqg23d.cloudfront.net/image.jpg');
            $this->fail('StravaApiRequestFailed was not thrown');
        } catch (StravaApiRequestFailed $e) {
            $this->assertSame(['Not Found', 404], [$e->getMessage(), $e->getStatusCode()]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystemOperator = $this->createMock(FilesystemOperator::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->clock = PausedClock::fromString('2025-11-02 12:43:20');
    }
}
