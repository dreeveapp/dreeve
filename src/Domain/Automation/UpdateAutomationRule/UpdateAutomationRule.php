<?php

declare(strict_types=1);

namespace App\Domain\Automation\UpdateAutomationRule;

use App\Domain\Automation\Action\ActionType;
use App\Domain\Automation\AutomationRuleId;
use App\Domain\Automation\Condition\ConditionType;
use App\Domain\Automation\ProvideAutomationRulePayload;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class UpdateAutomationRule extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;
    use ProvideAutomationRulePayload;

    /**
     * @param list<array{type: ConditionType, config: array<string, mixed>}> $conditions
     * @param list<array{type: ActionType, config: array<string, mixed>}>    $actions
     */
    private function __construct(
        private AutomationRuleId $automationRuleId,
        private string $label,
        private bool $isEnabled,
        private bool $stopProcessing,
        private array $conditions,
        private array $actions,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        return new self(
            automationRuleId: AutomationRuleId::fromString($input->string('automationRuleId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "automationRuleId" is required.')),
            label: $input->string('label') ?? throw CouldNotDeserializeCommand::invalidPayload('A non-empty "label" is required.'),
            isEnabled: $input->bool('enabled') ?? true,
            stopProcessing: $input->bool('stopProcessing') ?? true,
            conditions: self::parseComponents(
                input: $input,
                key: 'conditions',
                enum: ConditionType::class,
                label: 'condition',
            ),
            actions: self::parseComponents(
                input: $input,
                key: 'actions',
                enum: ActionType::class,
                label: 'action',
            ),
        );
    }

    public function getAutomationRuleId(): AutomationRuleId
    {
        return $this->automationRuleId;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    public function stopProcessing(): bool
    {
        return $this->stopProcessing;
    }

    /**
     * @return list<array{type: ConditionType, config: array<string, mixed>}>
     */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /**
     * @return list<array{type: ActionType, config: array<string, mixed>}>
     */
    public function getActions(): array
    {
        return $this->actions;
    }
}
