<?php

namespace App\Tests\Infrastructure\CQRS\Command\Bus\StoreAValueAndFailFromPayload;

use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class StoreAValueAndFailFromPayload extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    public static function fromPayload(Input $input): self
    {
        return new self();
    }
}
