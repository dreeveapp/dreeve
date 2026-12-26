<?php

namespace App\Domain\Strava;

use App\Application\Import\StravaImport\ImportChallenges\ImportChallengesCommandHandler;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Gear\GearId;
use App\Domain\Segment\SegmentId;
use App\Domain\Strava\RateLimit\StravaRateLimitHasBeenReached;
use App\Domain\Strava\RateLimit\StravaRateLimits;
use App\Infrastructure\Console\ConsoleOutputAware;
use App\Infrastructure\Logging\Monolog;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\String\Url;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use League\Flysystem\FilesystemOperator;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;
use Time\Duration;

#[WithMonologChannel('strava-api')]
class Strava implements ResetInterface
{
    use ConsoleOutputAware;

    private ?string $cachedAccessToken = null;
    /** @var array<mixed>|null */
    private ?array $cachedActivitiesResponse = null;
    private ?StravaRateLimits $stravaRateLimits = null;
    private readonly HttpClientInterface $client;

    public function __construct(
        HttpClientInterface $httpClient,
        #[\SensitiveParameter]
        private readonly StravaClientId $stravaClientId,
        #[\SensitiveParameter]
        private readonly StravaClientSecret $stravaClientSecret,
        #[\SensitiveParameter]
        private readonly StravaRefreshToken $stravaRefreshToken,
        private readonly FilesystemOperator $filesystemOperator,
        private readonly LoggerInterface $logger,
        private readonly Clock $clock,
    ) {
        $this->client = $httpClient->withOptions([
            'base_uri' => 'https://www.strava.com/',
            'max_duration' => 30,
        ]);
    }

    public function reset(): void
    {
        $this->cachedAccessToken = null;
        $this->cachedActivitiesResponse = null;
        $this->stravaRateLimits = null;
    }

    /**
     * @param array<mixed> $options
     */
    private function request(
        string $path,
        string $method = 'GET',
        array $options = []): string
    {
        // An application's 15-minute limit is reset at natural 15-minute intervals corresponding to 0, 15, 30 and 45 minutes after the hour.
        $minutesUntilNextFifteenMinuteInterval = (15 - ($this->clock->now()->getMinutesWithoutLeadingZero() % 15)) + 1;

        try {
            $response = $this->client->request($method, $path, $options);
            $headers = $response->getHeaders(false);

            // Not a rate limit error, or no rate limit info available.
            if (429 === $response->getStatusCode() && ($stravaRateLimits = StravaRateLimits::fromHeaders($headers)) instanceof StravaRateLimits) {
                if ($stravaRateLimits->dailyReadRateLimitHasBeenReached()) {
                    throw StravaRateLimitHasBeenReached::dailyReadLimit();
                }

                if ($stravaRateLimits->fifteenMinReadRateLimitHasBeenReached()) {
                    throw StravaRateLimitHasBeenReached::fifteenMinuteReadLimit($minutesUntilNextFifteenMinuteInterval);
                }
            }

            $content = $response->getContent();
        } catch (ExceptionInterface $e) {
            throw StravaApiRequestFailed::fromException($e);
        }

        $this->logger->info(new Monolog(
            $method,
            $path,
            'x-ratelimit-limit: '.implode(', ', $headers['x-ratelimit-limit'] ?? []),
            'x-ratelimit-usage: '.implode(', ', $headers['x-ratelimit-usage'] ?? []),
            'x-readratelimit-limit: '.implode(', ', $headers['x-readratelimit-limit'] ?? []),
            'x-readratelimit-usage: '.implode(', ', $headers['x-readratelimit-usage'] ?? []),
        ));

        if (($stravaRateLimits = StravaRateLimits::fromHeaders($headers)) instanceof StravaRateLimits) {
            $this->stravaRateLimits = $stravaRateLimits;
            if ($stravaRateLimits->fifteenMinReadRateLimitHasBeenReached()) {
                // The next request will hit the 15-minute rate limit. Pause and make sure the import does not crash.
                $this->getConsoleOutput()->writeln(sprintf(
                    '<comment>Whoa there! We are about to hit Strava’s 15-minute API rate limit. Taking a short %s-minute breather before getting back on track. Please be patient</comment>',
                    $minutesUntilNextFifteenMinuteInterval
                ));
                $this->clock->sleep(Duration::fromMinutes($minutesUntilNextFifteenMinuteInterval));
            }
        }

        return $content;
    }

    public function getRateLimit(): ?StravaRateLimits
    {
        return $this->stravaRateLimits;
    }

    public function verifyAccessToken(): void
    {
        try {
            $accessToken = $this->getAccessToken();
        } catch (StravaApiRequestFailed $e) {
            throw new InvalidStravaAccessToken(message: $e->getMessage(), code: $e->getCode(), previous: $e);
        }

        try {
            // Check if the access token has the required scopes.
            $this->client->request(
                'GET',
                'api/v3/athlete/activities',
                [
                    'headers' => [
                        'Authorization' => 'Bearer '.$accessToken,
                    ],
                    'query' => [
                        'per_page' => 1,
                    ],
                ]
            )->getContent();
        } catch (HttpExceptionInterface $e) {
            $response = $e->getResponse();
            if (401 === $response->getStatusCode()) {
                throw new InsufficientStravaAccessTokenScopes();
            }

            if (403 === $response->getStatusCode()) {
                $body = $response->getContent(false);
                if (str_contains($body, '"Forbidden"') && str_contains($body, '"Inactive"')) {
                    throw StravaApplicationIsInactive::create();
                }
            }

            throw StravaApiRequestFailed::fromException($e);
        } catch (ExceptionInterface $e) {
            throw StravaApiRequestFailed::fromException($e);
        }
    }

    public function getAccessToken(): string
    {
        if (!is_null($this->cachedAccessToken)) {
            return $this->cachedAccessToken;
        }

        $response = $this->request('oauth/token', 'POST', [
            'body' => [
                'client_id' => (string) $this->stravaClientId,
                'client_secret' => (string) $this->stravaClientSecret,
                'grant_type' => 'refresh_token',
                'refresh_token' => (string) $this->stravaRefreshToken,
            ],
        ]);

        $decodedResponse = Json::decode($response);
        if (empty($decodedResponse['access_token'])) {
            throw new \RuntimeException('Could not fetch Strava accessToken');
        }

        $this->cachedAccessToken = $decodedResponse['access_token'];

        return $decodedResponse['access_token'];
    }

    /**
     * @return array<mixed>
     */
    public function getAthlete(): array
    {
        return Json::decode($this->request('api/v3/athlete', 'GET', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
        ]));
    }

    /**
     * @return array<mixed>
     */
    public function getActivities(): array
    {
        if (!is_null($this->cachedActivitiesResponse)) {
            return $this->cachedActivitiesResponse;
        }

        $this->cachedActivitiesResponse = [];

        $page = 1;
        do {
            $activities = Json::decode($this->request('api/v3/athlete/activities', 'GET', [
                'headers' => [
                    'Authorization' => 'Bearer '.$this->getAccessToken(),
                ],
                'query' => [
                    'page' => $page,
                    'per_page' => 200,
                ],
            ]));

            $this->cachedActivitiesResponse = array_merge(
                $this->cachedActivitiesResponse,
                $activities
            );
            ++$page;
        } while (count($activities) > 0);

        return $this->cachedActivitiesResponse;
    }

    /**
     * @return array<mixed>
     */
    public function getActivity(ActivityId $activityId): array
    {
        return Json::decode($this->request('api/v3/activities/'.$activityId->toUnprefixedString(), 'GET', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
        ]));
    }

    /**
     * @return array<mixed>
     */
    public function getAllActivityStreams(ActivityId $activityId): array
    {
        return Json::decode($this->request('api/v3/activities/'.$activityId->toUnprefixedString().'/streams', 'GET', [
            'query' => [
                'keys' => implode(',', array_map(fn (StreamType $streamType): string => $streamType->value, StreamType::cases())),
            ],
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
        ]));
    }

    /**
     * @return array<mixed>
     */
    public function getActivityPhotos(ActivityId $activityId): array
    {
        return Json::decode($this->request('api/v3/activities/'.$activityId->toUnprefixedString().'/photos', 'GET', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
            'query' => [
                'size' => 5000,
            ],
        ]));
    }

    /**
     * @return array<mixed>
     */
    public function getGear(GearId $gearId): array
    {
        return Json::decode($this->request('api/v3/gear/'.$gearId->toUnprefixedString(), 'GET', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function getSegment(SegmentId $segmentId): array
    {
        return Json::decode($this->request('api/v3/segments/'.$segmentId->toUnprefixedString(), 'GET', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
        ]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getWebhookSubscription(): array
    {
        return Json::decode($this->request('api/v3/push_subscriptions', 'GET', [
            'query' => [
                'client_id' => (string) $this->stravaClientId,
                'client_secret' => (string) $this->stravaClientSecret,
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function createWebhookSubscription(Url $callbackUrl, string $verifyToken): array
    {
        return Json::decode($this->request('api/v3/push_subscriptions', 'POST', [
            'body' => [
                'client_id' => (string) $this->stravaClientId,
                'client_secret' => (string) $this->stravaClientSecret,
                'callback_url' => (string) $callbackUrl,
                'verify_token' => $verifyToken,
            ],
        ]));
    }

    public function deleteWebhookSubscription(string $subscriptionId): void
    {
        $this->request('api/v3/push_subscriptions/'.$subscriptionId, 'DELETE', [
            'query' => [
                'client_id' => (string) $this->stravaClientId,
                'client_secret' => (string) $this->stravaClientSecret,
            ],
        ]);
    }

    /**
     * @return array<mixed>
     */
    public function getChallengesOnTrophyCase(): array
    {
        if (!$this->filesystemOperator->fileExists('storage/files/strava-challenge-history.html')) {
            return [];
        }
        $contents = $this->filesystemOperator->read('storage/files/strava-challenge-history.html');
        if (ImportChallengesCommandHandler::DEFAULT_STRAVA_CHALLENGE_HISTORY === trim($contents)) {
            return [];
        }
        if (!preg_match_all('/<ul class=\'list-block-grid list-trophies\'>(?<matches>[\s\S]*)<\/ul>/U', $contents, $matches)) {
            throw new \RuntimeException('Could not fetch Strava challenges from trophy case');
        }
        if (!preg_match_all('/<li(?<matches>[\s\S]*)<\/li>/U', $matches['matches'][0], $matches)) {
            throw new \RuntimeException('Could not fetch Strava challenges from trophy case');
        }

        $challenges = [];
        foreach ($matches['matches'] as $match) {
            $match = str_replace(["\r", "\n"], '', $match);
            if (!preg_match('/<a[\s\S]*>(?<match>.*?)<\/a>[\s\S]*<\/h6>/', $match, $challengeName)) {
                throw new \RuntimeException('Could not fetch Strava challenge name');
            }
            if (!preg_match('/class=\'centered\'[\s\S]*title=\'(?<match>.*?)\'>/', $match, $teaser)) {
                throw new \RuntimeException('Could not fetch Strava challenge teaser');
            }
            if (!preg_match('/<img[\s\S]* src="(?<match>.*?)"/', $match, $logoUrl)) {
                throw new \RuntimeException('Could not fetch Strava challenge logoUrl');
            }
            if (!preg_match('/<a str-on="click" [\s\S]*href="\/challenges\/(?<match>.*?)"[\s\S]*<\/a>/', $match, $url)) {
                throw new \RuntimeException('Could not fetch Strava challenge url');
            }
            if (!preg_match('/<img[\s\S]*data-trophy-challenge-id="(?<match>.*?)"[\s\S]*src="[\s\S]*"[\s\S]*\/>/', $match, $challengeId)) {
                throw new \RuntimeException('Could not fetch Strava challenge challengeId');
            }
            if (!preg_match('/<time class=\'timestamp\'>(?<match>.*?)<\/time>/', $match, $completedOn)) {
                throw new \RuntimeException('Could not fetch Strava challenge timestamp');
            }
            if (in_array(trim($completedOn['match']), ['', '0'], true)) {
                throw new \RuntimeException('Could not fetch Strava challenge timestamp');
            }

            $challenges[] = [
                'completedOn' => SerializableDateTime::createFromFormat('d M Y H:i:s', '01 '.trim($completedOn['match']).' 00:00:00'),
                'name' => $challengeName['match'],
                'teaser' => $teaser['match'],
                'logo_url' => $logoUrl['match'],
                'url' => $url['match'],
                'challenge_id' => $challengeId['match'],
            ];
        }

        return $challenges;
    }

    public function downloadImage(string $uri): string
    {
        try {
            return $this->client->request('GET', $uri)->getContent();
        } catch (ExceptionInterface $e) {
            throw StravaApiRequestFailed::fromException($e);
        }
    }
}
