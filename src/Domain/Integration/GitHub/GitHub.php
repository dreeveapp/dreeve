<?php

declare(strict_types=1);

namespace App\Domain\Integration\GitHub;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GitHub
{
    private HttpClientInterface $client;

    public function __construct(
        HttpClientInterface $httpClient,
    ) {
        $this->client = $httpClient->withOptions([
            'base_uri' => 'https://api.github.com/',
            'max_duration' => 30,
        ]);
    }

    public function getLatestRelease(): string
    {
        return $this->client->request(
            method: 'GET',
            url: 'repos/dreeveapp/dreeve/releases/latest',
        )->toArray()['name'];
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<int, array<string, mixed>>
     */
    public function getWorkflowRuns(array $query = []): array
    {
        return $this->client->request(
            method: 'GET',
            url: 'repos/dreeveapp/dreeve/actions/runs',
            options: ['query' => $query],
        )->toArray()['workflow_runs'];
    }
}
