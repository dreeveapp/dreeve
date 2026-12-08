<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

enum LogChannel: string
{
    case STRAVA_API = 'strava-api';
    case CONSOLE_OUTPUT = 'console-output';
    case DAEMON = 'daemon';
    case WEBHOOKS = 'webhooks';
    case ERRORS = 'errors';

    public function label(): string
    {
        return match ($this) {
            self::STRAVA_API => 'Strava API',
            self::CONSOLE_OUTPUT => 'CLI output',
            self::DAEMON => 'Daemon',
            self::WEBHOOKS => 'Strava webhooks',
            self::ERRORS => 'Application errors',
        };
    }
}
