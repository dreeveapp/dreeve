<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\Log\DeleteGearMaintenanceLog;

use App\Domain\Gear\Maintenance\Log\GearMaintenanceLogId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteGearMaintenanceLog extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private GearMaintenanceLogId $gearMaintenanceLogId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            gearMaintenanceLogId: GearMaintenanceLogId::fromString(Input::from($payload)->string('gearMaintenanceLogId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearMaintenanceLogId" is required.')),
        );
    }

    public function getGearMaintenanceLogId(): GearMaintenanceLogId
    {
        return $this->gearMaintenanceLogId;
    }
}
