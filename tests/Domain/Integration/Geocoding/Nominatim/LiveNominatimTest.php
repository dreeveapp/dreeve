<?php

declare(strict_types=1);

namespace App\Tests\Domain\Integration\Geocoding\Nominatim;

use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Integration\Geocoding\Nominatim\CouldNotReverseGeocodeAddress;
use App\Domain\Integration\Geocoding\Nominatim\LiveNominatim;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LiveNominatimTest extends TestCase
{
    public function testReverseGeocode(): void
    {
        $nominatim = new LiveNominatim(
            httpClient: new MockHttpClient(
                responseFactory: fn (string $method, string $url, array $options): MockResponse => match ([$method, $url, $options['query'], $options['normalized_headers']['user-agent'], $options['max_duration']]) {
                    ['GET', 'https://nominatim.openstreetmap.org/reverse?lat=80&lon=100&format=json', ['lat' => 80.0, 'lon' => 100.0, 'format' => 'json'], ['User-Agent: Dreeve App'], 30.0] => new MockResponse(Json::encode([
                        'address' => ['state' => 'BruHHE'],
                    ])),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            ),
            clock: PausedClock::fromString('2023-10-17 16:15:04'),
        );

        $this->assertEquals(
            ['state' => 'BruHHE', RouteGeography::IS_REVERSE_GEOCODED => true],
            $nominatim->reverseGeocode(
                Coordinate::createFromLatAndLng(
                    latitude: Latitude::fromString('80'),
                    longitude: Longitude::fromString('100'),
                )
            )
        );
    }

    public function testReverseGeocodeWhenException(): void
    {
        $this->expectExceptionObject(new CouldNotReverseGeocodeAddress());

        $nominatim = new LiveNominatim(
            httpClient: new MockHttpClient(
                responseFactory: new MockResponse(info: ['error' => 'test']),
            ),
            clock: PausedClock::fromString('2023-10-17 16:15:04'),
        );

        $nominatim->reverseGeocode(
            Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('80'),
                longitude: Longitude::fromString('100'),
            )
        );
    }

    public function testReverseGeocodeWhenError(): void
    {
        $this->expectExceptionObject(new CouldNotReverseGeocodeAddress());

        $nominatim = new LiveNominatim(
            httpClient: new MockHttpClient(
                responseFactory: fn (string $method, string $url): MockResponse => match ([$method, strtok($url, '?')]) {
                    ['GET', 'https://nominatim.openstreetmap.org/reverse'] => new MockResponse(Json::encode([
                        'error' => ['lollolo'],
                    ])),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            ),
            clock: PausedClock::fromString('2023-10-17 16:15:04'),
        );

        $nominatim->reverseGeocode(
            Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('80'),
                longitude: Longitude::fromString('100'),
            )
        );
    }
}
