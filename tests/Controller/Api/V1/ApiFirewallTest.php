<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api\V1;

use App\Domain\Settings\DbalSettingsRepository;
use App\Domain\Settings\SettingsName;
use App\Infrastructure\Security\Token\ApiToken;
use App\Infrastructure\Security\Token\McpToken;
use App\Infrastructure\Security\Visitor;
use App\Infrastructure\Serialization\Json;
use App\Tests\Controller\ControllerWebTestCase;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

class ApiFirewallTest extends ControllerWebTestCase
{
    private ApiToken $token;

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('provideRequestsWithoutAValidToken')]
    public function testItRejectsARequestWithoutAValidToken(array $server): void
    {
        $this->client->request('GET', '/api/v1/status', server: $server);

        $response = $this->client->getResponse();
        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $this->assertSame('Bearer realm="Dreeve"', $response->headers->get('WWW-Authenticate'));
        $this->assertSame('invalid_token', Json::decode((string) $response->getContent())['error']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideRequestsWithoutAValidToken(): iterable
    {
        yield 'no Authorization header' => [[]];
        yield 'another token' => [['HTTP_AUTHORIZATION' => 'Bearer drv_'.str_repeat('a', 64)]];
        yield 'empty bearer token' => [['HTTP_AUTHORIZATION' => 'Bearer ']];
        yield 'another scheme' => [['HTTP_AUTHORIZATION' => 'Basic YWRtaW46YWRtaW4=']];
        yield 'token shape the extractor does not match' => [['HTTP_AUTHORIZATION' => 'Bearer drv:whatever']];
    }

    #[DataProvider('provideUnroutedPaths')]
    public function testItAnswersJsonForAnUnroutedPath(string $path): void
    {
        $this->client->request('GET', $path, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $response = $this->client->getResponse();
        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $this->assertSame([
            'error' => 'not_found',
            'message' => 'This API endpoint does not exist.',
        ], Json::decode((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnroutedPaths(): iterable
    {
        yield 'the prefix itself' => ['/api/v1'];
        yield 'a nested path' => ['/api/v1/nope'];
        yield 'a deeply nested path' => ['/api/v1/activity/upload/nope'];
    }

    public function testItDoesNotClaimALookalikePrefix(): void
    {
        $this->client->request('GET', '/api/v10/status');

        // The app shell answers this one, the API firewall must not turn it into a 401.
        $this->assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
        $this->assertStringContainsString('text/html', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testItDoesNotStartASession(): void
    {
        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testItLogsARejectedToken(): void
    {
        $rejectedToken = 'drv_'.str_repeat('a', 64);

        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$rejectedToken]);

        [$record] = $this->getContainer()->get('monolog.handler.login_attempts')->getRecords();
        $this->assertSame(Level::Warning, $record->level);
        $this->assertSame([
            'method' => 'token',
            'username' => null,
            'ip' => '127.0.0.1',
            'user_agent' => 'Symfony BrowserKit',
            'reason' => 'Invalid credentials.',
        ], $record->context);
        $this->assertStringNotContainsString($rejectedToken, Json::encode($record->toArray()));
    }

    public function testItDoesNotLogAnAcceptedToken(): void
    {
        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->getContainer()->get('monolog.handler.login_attempts')->getRecords());
    }

    public function testItDoesNotLeakTheApiUserIntoTheNextRequest(): void
    {
        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);
        $this->assertTrue($this->getContainer()->get(Visitor::class)->isAuthenticated());

        $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertFalse($this->getContainer()->get(Visitor::class)->isAuthenticated());
    }

    public function testItAnswers401RatherThanRedirectingToTheLoginPage(): void
    {
        /** @var DbalSettingsRepository $settingsRepository */
        $settingsRepository = $this->getContainer()->get(DbalSettingsRepository::class);
        $settingsRepository->save(SettingsName::REQUIRES_AUTHENTICATION, true);

        $this->client->request('GET', '/api/v1/status');

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    public function testItRejectsEverythingWhenNoKeyIsConfigured(): void
    {
        $this->withApiKey('');

        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    public function testItRejectsTheMcpKey(): void
    {
        $mcpKey = McpToken::generate();
        $this->withMcpKey((string) $mcpKey);

        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$mcpKey]);

        $response = $this->client->getResponse();
        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertSame('Bearer realm="Dreeve", error="insufficient_scope"', $response->headers->get('WWW-Authenticate'));
        $this->assertSame('insufficient_scope', Json::decode((string) $response->getContent())['error']);
    }

    public function testItRejectsEverythingWhenTheConfiguredKeyIsMalformed(): void
    {
        // Strict format validation makes this reachable: the key is set, but unusable.
        $this->withApiKey('replace-me');

        $this->client->request('GET', '/api/v1/status', server: ['HTTP_AUTHORIZATION' => 'Bearer replace-me']);

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    #[\Override]
    protected function prepareEnvironment(): void
    {
        // Runs before createClient(), so the container is built with the key already in place.
        $this->token = ApiToken::generate();
        $_SERVER['DREEVE_API_KEY'] = $_ENV['DREEVE_API_KEY'] = (string) $this->token;
    }
}
