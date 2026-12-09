<?php

declare(strict_types=1);

namespace App\Tests\Domain\Integration\Weather\OpenMeteo;

use App\Domain\Integration\Weather\OpenMeteo\LiveOpenMeteo;
use App\Domain\Integration\Weather\OpenMeteo\OpenMeteoArchiveApiCallHasFailed;
use App\Domain\Integration\Weather\OpenMeteo\OpenMeteoForecastApiCallHasFailed;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LiveOpenMeteoTest extends TestCase
{
    use MatchesSnapshots;

    public function testGetWeatherStats(): void
    {
        $liveOpenMeteo = new LiveOpenMeteo(
            httpClient: new MockHttpClient(
                responseFactory: function (string $method, string $url, array $options): MockResponse {
                    if (['GET', 'https://api.open-meteo.com/v1/forecast', 30.0] !== [$method, strtok($url, '?'), $options['max_duration']]) {
                        throw new \LogicException(sprintf('Unexpected request to "%s"', $url));
                    }
                    $this->assertMatchesJsonSnapshot(['query' => $options['query']]);

                    return new MockResponse(Json::encode([]));
                },
            ),
            clock: PausedClock::on(SerializableDateTime::fromString('2023-10-31')),
        );

        $liveOpenMeteo->getWeatherStats(
            coordinate: Coordinate::createFromLatAndLng(
                Latitude::fromString('80'),
                Longitude::fromString('100')
            ),
            date: SerializableDateTime::fromString('2023-10-31'),
        );
    }

    public function testGetWeatherStatsInArchive(): void
    {
        $liveOpenMeteo = new LiveOpenMeteo(
            httpClient: new MockHttpClient(
                responseFactory: function (string $method, string $url, array $options): MockResponse {
                    if (['GET', 'https://archive-api.open-meteo.com/v1/archive', 30.0] !== [$method, strtok($url, '?'), $options['max_duration']]) {
                        throw new \LogicException(sprintf('Unexpected request to "%s"', $url));
                    }
                    $this->assertMatchesJsonSnapshot(['query' => $options['query']]);

                    return new MockResponse(Json::encode([]));
                },
            ),
            clock: PausedClock::on(SerializableDateTime::fromString('2023-10-31')),
        );

        $liveOpenMeteo->getWeatherStats(
            coordinate: Coordinate::createFromLatAndLng(
                Latitude::fromString('80'),
                Longitude::fromString('100')
            ),
            date: SerializableDateTime::fromString('2023-09-31'),
        );
    }

    public function testGetWeatherStatsWhenForecastApiIsUnavailable(): void
    {
        $liveOpenMeteo = new LiveOpenMeteo(
            httpClient: new MockHttpClient(
                responseFactory: fn (string $method, string $url): MockResponse => match (strtok($url, '?')) {
                    'https://api.open-meteo.com/v1/forecast' => new MockResponse(
                        Json::encode(['reason' => 'The service is overloaded', 'error' => true]),
                        ['http_code' => 503],
                    ),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            ),
            clock: PausedClock::on(SerializableDateTime::fromString('2023-10-31')),
        );

        $this->expectExceptionObject(new OpenMeteoForecastApiCallHasFailed());

        $liveOpenMeteo->getWeatherStats(
            coordinate: Coordinate::createFromLatAndLng(
                Latitude::fromString('80'),
                Longitude::fromString('100')
            ),
            date: SerializableDateTime::fromString('2023-10-31'),
        );
    }

    public function testGetWeatherStatsWhenArchiveApiIsUnavailable(): void
    {
        $liveOpenMeteo = new LiveOpenMeteo(
            httpClient: new MockHttpClient(
                responseFactory: fn (string $method, string $url): MockResponse => match (strtok($url, '?')) {
                    'https://archive-api.open-meteo.com/v1/archive' => new MockResponse(
                        Json::encode(['reason' => 'The service is overloaded', 'error' => true]),
                        ['http_code' => 503],
                    ),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            ),
            clock: PausedClock::on(SerializableDateTime::fromString('2023-10-31')),
        );

        $this->expectExceptionObject(new OpenMeteoArchiveApiCallHasFailed());

        $liveOpenMeteo->getWeatherStats(
            coordinate: Coordinate::createFromLatAndLng(
                Latitude::fromString('80'),
                Longitude::fromString('100')
            ),
            date: SerializableDateTime::fromString('2023-09-31'),
        );
    }
}
