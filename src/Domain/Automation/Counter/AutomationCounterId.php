<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\ValueObject\Identifier\Identifier;

final readonly class AutomationCounterId extends Identifier
{
    public static function getPrefix(): string
    {
        return 'counter-';
    }
}
