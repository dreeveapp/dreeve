<?php

namespace App\Tests\Infrastructure\CQRS\Command\Deserialize;

use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DuplicateDeserializableCommandStub extends DomainCommand implements DeserializableCommand
{
    public static function getCommandName(): string
    {
        return 'test-deserializable-command';
    }

    public static function fromPayload(Input $input): self
    {
        return new self();
    }
}
