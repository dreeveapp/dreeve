<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\CQRS\Command\Bus\CommandHandlers;

use App\Infrastructure\CQRS\Command\DomainCommand;

final readonly class RunSomething extends DomainCommand
{
}
