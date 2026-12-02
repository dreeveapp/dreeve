<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\DeleteGearMaintenanceComponent;

use App\Domain\Gear\Maintenance\GearComponentId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteGearMaintenanceComponent extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private GearComponentId $gearComponentId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            gearComponentId: GearComponentId::fromString(Input::from($payload)->string('gearComponentId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearComponentId" is required.')),
        );
    }

    public function getGearComponentId(): GearComponentId
    {
        return $this->gearComponentId;
    }
}
