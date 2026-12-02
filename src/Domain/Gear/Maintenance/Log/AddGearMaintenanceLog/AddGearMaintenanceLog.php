<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\Log\AddGearMaintenanceLog;

use App\Domain\Gear\GearId;
use App\Domain\Gear\Maintenance\Task\MaintenanceTaskId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class AddGearMaintenanceLog extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private GearId $gearId,
        private MaintenanceTaskId $maintenanceTaskId,
        private SerializableDateTime $performedOn,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);
        $performedOn = $input->string('performedOn') ?? throw CouldNotDeserializeCommand::invalidPayload('A "performedOn" is required.');

        try {
            $performedOn = SerializableDateTime::fromString($performedOn);
        } catch (\Throwable) {
            throw CouldNotDeserializeCommand::invalidPayload('The "performedOn" is not a valid date.');
        }

        return new self(
            gearId: GearId::fromString($input->string('gearId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearId" is required.')),
            maintenanceTaskId: MaintenanceTaskId::fromString($input->string('maintenanceTaskId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "maintenanceTaskId" is required.')),
            performedOn: $performedOn,
        );
    }

    public function getGearId(): GearId
    {
        return $this->gearId;
    }

    public function getMaintenanceTaskId(): MaintenanceTaskId
    {
        return $this->maintenanceTaskId;
    }

    public function getPerformedOn(): SerializableDateTime
    {
        return $this->performedOn;
    }
}
