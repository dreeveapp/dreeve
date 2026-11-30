<?php

namespace App\Tests\Infrastructure\CQRS\Command\Deserialize;

use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\DomainCommand;

final readonly class DuplicateDeserializableCommandStub extends DomainCommand implements DeserializableCommand
{
    public static function getCommandName(): string
    {
        return 'test-deserializable-command';
    }

    public static function fromPayload(array $payload): self
    {
        return new self();
    }
}
