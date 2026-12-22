<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteAutomationCounter extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private AutomationCounterId $id,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        try {
            $id = AutomationCounterId::fromString(
                $input->string('id') ?? throw CouldNotDeserializeCommand::invalidPayload('A counter id is required.'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw CouldNotDeserializeCommand::invalidPayload('The counter id is invalid.');
        }

        return new self($id);
    }

    public function getId(): AutomationCounterId
    {
        return $this->id;
    }
}
