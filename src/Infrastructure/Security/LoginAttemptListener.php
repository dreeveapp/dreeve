<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Infrastructure\Http\ClientIpResolver;
use App\Infrastructure\Security\Oidc\OidcAuthenticator;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\FormLoginAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[WithMonologChannel('login-attempts')]
final readonly class LoginAttemptListener
{
    private const string TOKEN_FIREWALL = 'token';

    public function __construct(
        private LoggerInterface $logger,
        private ClientIpResolver $clientIpResolver,
    ) {
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if (self::TOKEN_FIREWALL === $event->getFirewallName()) {
            return;
        }

        $this->logger->info(
            message: 'Login succeeded',
            context: $this->buildContext(
                firewallName: $event->getFirewallName(),
                authenticator: $event->getAuthenticator(),
                passport: $event->getPassport(),
                request: $event->getRequest(),
            ),
        );
    }

    #[AsEventListener]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $exception = $event->getException();

        $this->logger->warning(
            message: 'Login failed',
            context: [
                ...$this->buildContext(
                    firewallName: $event->getFirewallName(),
                    authenticator: $event->getAuthenticator(),
                    passport: $event->getPassport(),
                    request: $event->getRequest(),
                ),
                'reason' => strtr($exception->getMessageKey(), $exception->getMessageData()),
            ],
        );
    }

    /**
     * @return array{method: string, username: ?string, ip: ?string, user_agent: ?string}
     */
    private function buildContext(string $firewallName, AuthenticatorInterface $authenticator, ?Passport $passport, Request $request): array
    {
        return [
            'method' => match (true) {
                self::TOKEN_FIREWALL === $firewallName => 'token',
                $authenticator instanceof FormLoginAuthenticator => 'password',
                $authenticator instanceof OidcAuthenticator => 'single-sign-on',
                $authenticator instanceof RememberMeAuthenticator => 'remember-me',
                default => $authenticator::class,
            },
            'username' => $passport?->getBadge(UserBadge::class)?->getUserIdentifier(),
            'ip' => $this->clientIpResolver->resolve($request),
            'user_agent' => $request->headers->get('User-Agent'),
        ];
    }
}
