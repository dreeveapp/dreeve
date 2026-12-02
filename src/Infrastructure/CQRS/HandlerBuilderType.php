<?php

declare(strict_types=1);

namespace App\Infrastructure\CQRS;

enum HandlerBuilderType: string
{
    case COMMAND_HANDLER = 'CommandHandler';
    case QUERY_HANDLER = 'QueryHandler';

    public function tag(): string
    {
        return match ($this) {
            self::COMMAND_HANDLER => 'app.command_handler',
            self::QUERY_HANDLER => 'app.query_handler',
        };
    }

    public function bus(): string
    {
        return match ($this) {
            self::COMMAND_HANDLER => 'command.bus',
            self::QUERY_HANDLER => 'query.bus',
        };
    }
}
