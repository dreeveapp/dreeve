<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class SaveAutomationCounter extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private ?AutomationCounterId $id,
        private string $name,
        private int $currentValue,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $id = null;
        if (null !== $value = $input->string('id')) {
            try {
                $id = AutomationCounterId::fromString($value);
            } catch (\InvalidArgumentException) {
                throw CouldNotDeserializeCommand::invalidPayload('The counter id is invalid.');
            }
        }

        return new self(
            id: $id,
            name: $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A counter name is required.'),
            currentValue: $input->int('currentValue') ?? throw CouldNotDeserializeCommand::invalidPayload('A valid counter value is required.'),
        );
    }

    public function getId(): ?AutomationCounterId
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCurrentValue(): int
    {
        return $this->currentValue;
    }
}
