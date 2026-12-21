<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\LoginLogoutRequestHandler;
use App\Infrastructure\Security\Oidc\OidcConfig;
use Monolog\Level;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

class LoginLogoutRequestHandlerTest extends AdminWebTestCase
{
    public function testLoginPageIsAccessibleForAnonymousUsers(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('input[name="_username"]'));
        $this->assertCount(1, $crawler->filter('input[name="_password"]'));
        $this->assertCount(1, $crawler->filter('input[name="_csrf_token"]'));
        $this->assertCount(0, $crawler->filter('a[href$="/admin/login/oidc"]'));
        $this->assertSame('Remember me for 30 days', $crawler->filter('input[name="_remember_me"] + span')->text());
    }

    public function testAuthenticatedUsersAreRedirectedAwayFromTheLoginPage(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/login');

        $this->assertResponseRedirects('/admin/upload');
    }

    public function testCanLogInWithValidCredentials(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        $this->client->submit($crawler->filter('form')->form([
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
        ]));

        $this->assertResponseRedirects('/admin/upload');

        [$record] = static::getContainer()->get('monolog.handler.login_attempts')->getRecords();
        $this->assertSame(Level::Info, $record->level);
        $this->assertSame('Login succeeded', $record->message);
        $this->assertSame([
            'method' => 'password',
            'username' => self::ADMIN_USERNAME,
            'ip' => '127.0.0.1',
            'user_agent' => 'Symfony BrowserKit',
        ], $record->context);

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testCannotLogInWithInvalidCredentials(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        $this->client->submit($crawler->filter('form')->form([
            '_username' => self::ADMIN_USERNAME,
            '_password' => 'wrong-password',
        ]));

        $this->assertResponseRedirects('/admin/login');

        [$record] = static::getContainer()->get('monolog.handler.login_attempts')->getRecords();
        $this->assertSame(Level::Warning, $record->level);
        $this->assertSame('Login failed', $record->message);
        $this->assertSame([
            'method' => 'password',
            'username' => self::ADMIN_USERNAME,
            'ip' => '127.0.0.1',
            'user_agent' => 'Symfony BrowserKit',
            'reason' => 'Invalid credentials.',
        ], $record->context);

        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.text-red-700'));
    }

    public function testLoginIsThrottledAfterTooManyFailedAttempts(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $crawler = $this->client->request('GET', '/admin/login');
            $this->client->submit($crawler->filter('form')->form([
                '_username' => self::ADMIN_USERNAME,
                '_password' => 'wrong-password',
            ]));
        }

        $crawler = $this->client->request('GET', '/admin/login');
        $this->client->submit($crawler->filter('form')->form([
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
        ]));

        $this->assertResponseRedirects('/admin/login');

        [$record] = static::getContainer()->get('monolog.handler.login_attempts')->getRecords();
        $this->assertSame(Level::Warning, $record->level);
        $this->assertStringContainsString('Too many failed login attempts', $record->context['reason']);
        $this->assertStringNotContainsString('%minutes%', $record->context['reason']);

        $crawler = $this->client->followRedirect();
        $this->assertStringContainsString('Too many failed login attempts', $crawler->filter('.text-red-700')->text());
    }

    public function testARememberedLoginIsLogged(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        $this->client->submit($crawler->filter('form')->form([
            '_username' => self::ADMIN_USERNAME,
            '_password' => self::ADMIN_PASSWORD,
            '_remember_me' => true,
        ]));
        $rememberMeCookie = array_find(
            $this->client->getResponse()->headers->getCookies(),
            fn (Cookie $cookie): bool => 'REMEMBERME' === $cookie->getName(),
        );
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new BrowserCookie('REMEMBERME', (string) $rememberMeCookie?->getValue()));

        $this->client->request('GET', '/admin/upload');
        $this->assertResponseIsSuccessful();

        [$record] = static::getContainer()->get('monolog.handler.login_attempts')->getRecords();
        $this->assertSame(Level::Info, $record->level);
        $this->assertSame('Login succeeded', $record->message);
        $this->assertSame('remember-me', $record->context['method']);
        $this->assertSame(self::ADMIN_USERNAME, $record->context['username']);
    }

    public function testLoggingOutRedirectsToTheLoginPage(): void
    {
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/upload');
        $this->assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('form[action$="/admin/logout"]')->form());
        $this->assertResponseRedirects('/admin/login');

        $this->client->request('GET', '/admin/upload');
        $this->assertResponseRedirects('/admin/login', Response::HTTP_FOUND);
    }

    public function testLogoutIsHandledByTheFirewall(): void
    {
        $handler = new LoginLogoutRequestHandler(
            $this->createStub(Environment::class),
            $this->createStub(Security::class),
            $this->createStub(UrlGeneratorInterface::class),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $this->expectExceptionObject(new \LogicException('Intercepted by the logout key on the firewall.'));

        $handler->logout();
    }
}
