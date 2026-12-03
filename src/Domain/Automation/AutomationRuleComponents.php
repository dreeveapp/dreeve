<?php

declare(strict_types=1);

namespace App\Domain\Automation;

use App\Domain\Automation\Action\Actions;
use App\Domain\Automation\Action\ActionType;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredAction;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredActions;
use App\Domain\Automation\Condition\Conditions;
use App\Domain\Automation\Condition\ConditionType;
use App\Domain\Automation\Condition\ConfiguredCondition\ConfiguredCondition;
use App\Domain\Automation\Condition\ConfiguredCondition\ConfiguredConditions;
use App\Infrastructure\Serialization\Input;

final readonly class AutomationRuleComponents
{
    public function __construct(
        private Conditions $conditions,
        private Actions $actions,
    ) {
    }

    /**
     * @param list<array{type: ConditionType, config: array<string, mixed>}> $rawConditions
     *
     * @throws InvalidAutomationRule
     */
    public function buildConditions(array $rawConditions): ConfiguredConditions
    {
        $configured = ConfiguredConditions::empty();
        foreach ($rawConditions as $raw) {
            $condition = $this->conditions->get($raw['type']);
            $configuration = $this->coerce($condition->getDefaultConfiguration(), $raw['config']);
            $condition->guardValidConfiguration($configuration);

            $configured->add(new ConfiguredCondition($raw['type'], $configuration));
        }

        return $configured;
    }

    /**
     * @param list<array{type: ActionType, config: array<string, mixed>}> $rawActions
     *
     * @throws InvalidAutomationRule
     */
    public function buildActions(array $rawActions): ConfiguredActions
    {
        $configured = ConfiguredActions::empty();
        foreach ($rawActions as $raw) {
            $action = $this->actions->get($raw['type']);
            $configuration = $this->coerce($action->getDefaultConfiguration(), $raw['config']);
            $action->guardValidConfiguration($configuration);

            $configured->add(new ConfiguredAction($raw['type'], $configuration));
        }

        return $configured;
    }

    /**
     * @param array<string, mixed> $submitted
     */
    private function coerce(RuleConfiguration $defaults, array $submitted): RuleConfiguration
    {
        $configuration = RuleConfiguration::empty();

        $input = Input::from($submitted);

        foreach ($defaults->toArray() as $key => $default) {
            $configuration->add(
                key: $key,
                value: match (true) {
                    is_bool($default) => $input->bool($key) ?? false,
                    is_int($default) => $input->int($key) ?? $default,
                    is_float($default) => $input->float($key) ?? $default,
                    is_array($default) => $input->array($key) ?? [],
                    is_string($default) => $input->string($key) ?? $default,
                    default => $input->string($key),
                },
            );
        }

        return $configuration;
    }
}
