<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\Log\UpdateGearMaintenanceLog;

use App\Domain\Gear\Maintenance\Log\GearMaintenanceLogId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class UpdateGearMaintenanceLog extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private GearMaintenanceLogId $gearMaintenanceLogId,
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
            gearMaintenanceLogId: GearMaintenanceLogId::fromString($input->string('gearMaintenanceLogId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearMaintenanceLogId" is required.')),
            performedOn: $performedOn,
        );
    }

    public function getGearMaintenanceLogId(): GearMaintenanceLogId
    {
        return $this->gearMaintenanceLogId;
    }

    public function getPerformedOn(): SerializableDateTime
    {
        return $this->performedOn;
    }
}
