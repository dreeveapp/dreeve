<?php

declare(strict_types=1);

namespace App\Domain\Gear\DeleteGear;

use App\Domain\Gear\GearId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteGear extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private GearId $gearId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            gearId: GearId::fromString(Input::from($payload)->string('gearId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearId" is required.')),
        );
    }

    public function getGearId(): GearId
    {
        return $this->gearId;
    }
}
