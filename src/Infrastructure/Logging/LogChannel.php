<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Domain\Import\ImportMode;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum LogChannel: string implements TranslatableInterface
{
    case ERRORS = 'errors';
    case DAEMON = 'daemon';
    case CONSOLE_OUTPUT = 'console-output';
    case LOGIN_ATTEMPTS = 'login-attempts';
    case STRAVA_API = 'strava-api';
    case WEBHOOKS = 'webhooks';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::ERRORS => $translator->trans('Application errors', domain: 'admin', locale: $locale),
            self::DAEMON => $translator->trans('Daemon', domain: 'admin', locale: $locale),
            self::CONSOLE_OUTPUT => $translator->trans('CLI output', domain: 'admin', locale: $locale),
            self::LOGIN_ATTEMPTS => $translator->trans('Login attempts', domain: 'admin', locale: $locale),
            self::STRAVA_API => $translator->trans('Strava API', domain: 'admin', locale: $locale),
            self::WEBHOOKS => $translator->trans('Strava webhooks', domain: 'admin', locale: $locale),
        };
    }

    public function isAvailableFor(ImportMode $importMode): bool
    {
        return match ($this) {
            self::STRAVA_API, self::WEBHOOKS => $importMode->isStravaApi(),
            self::ERRORS, self::DAEMON, self::CONSOLE_OUTPUT, self::LOGIN_ATTEMPTS => true,
        };
    }
}
