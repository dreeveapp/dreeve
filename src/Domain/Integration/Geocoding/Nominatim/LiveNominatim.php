<?php

declare(strict_types=1);

namespace App\Domain\Integration\Geocoding\Nominatim;

use App\Application\AppName;
use App\Domain\Activity\Route\RouteGeography;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Time\Duration;

final readonly class LiveNominatim implements Nominatim
{
    private HttpClientInterface $client;

    public function __construct(
        HttpClientInterface $httpClient,
        private Clock $clock,
    ) {
        $this->client = $httpClient->withOptions([
            'base_uri' => 'https://nominatim.openstreetmap.org/',
            'headers' => ['User-Agent' => AppName::LABEL.' App'],
            'max_duration' => 30,
        ]);
    }

    public function reverseGeocode(Coordinate $coordinate): array
    {
        try {
            $response = $this->client->request(
                method: 'GET',
                url: 'reverse',
                options: [
                    'query' => [
                        'lat' => $coordinate->getLatitude()->toFloat(),
                        'lon' => $coordinate->getLongitude()->toFloat(),
                        'format' => 'json',
                    ],
                ],
            )->toArray();
            $this->clock->sleep(Duration::fromSeconds(1));
        } catch (ExceptionInterface) {
            throw new CouldNotReverseGeocodeAddress();
        }

        if (!isset($response['address'])) {
            throw new CouldNotReverseGeocodeAddress();
        }

        return [
            ...$response['address'],
            RouteGeography::IS_REVERSE_GEOCODED => true,
        ];
    }
}
