<?php

declare(strict_types=1);

namespace App\Infrastructure\CQRS\Command\Deserialize;

use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\Serialization\Input;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureResourceTag;

#[AutoconfigureResourceTag('app.deserializable_command')]
interface DeserializableCommand extends Command
{
    public static function getCommandName(): string;

    public static function fromPayload(Input $input): self;
}
