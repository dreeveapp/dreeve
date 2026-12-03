<?php

declare(strict_types=1);

namespace App\Domain\Automation;

use App\Domain\Automation\Action\ActionType;
use App\Domain\Automation\Condition\ConditionType;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;

trait ProvideAutomationRulePayload
{
    /**
     * @return list<array{type: ConditionType, config: array<string, mixed>}>
     */
    private static function parseConditions(Input $input): array
    {
        $items = $input->array('conditions');
        if (null === $items || [] === $items) {
            throw CouldNotDeserializeCommand::invalidPayload('At least one condition is required.');
        }

        $conditions = [];
        foreach ($items as $item) {
            $component = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $type = $component->string('type') ?? throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $config = $component->array('config');
            if (null === $config && $component->has('config')) {
                throw CouldNotDeserializeCommand::invalidPayload('A component "config" must be an object.');
            }
            $conditions[] = [
                'type' => ConditionType::tryFrom($type) ?? throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid condition type "%s".', $type)),
                'config' => $config ?? [],
            ];
        }

        return $conditions;
    }

    /**
     * @return list<array{type: ActionType, config: array<string, mixed>}>
     */
    private static function parseActions(Input $input): array
    {
        $items = $input->array('actions');
        if (null === $items || [] === $items) {
            throw CouldNotDeserializeCommand::invalidPayload('At least one action is required.');
        }

        $actions = [];
        foreach ($items as $item) {
            $component = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $type = $component->string('type') ?? throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $config = $component->array('config');
            if (null === $config && $component->has('config')) {
                throw CouldNotDeserializeCommand::invalidPayload('A component "config" must be an object.');
            }
            $actions[] = [
                'type' => ActionType::tryFrom($type) ?? throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid action type "%s".', $type)),
                'config' => $config ?? [],
            ];
        }

        return $actions;
    }
}
