<?php

declare(strict_types=1);

namespace App\Domain\Automation;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;

trait ProvideAutomationRulePayload
{
    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return list<array{type: T, config: array<string, mixed>}>
     */
    private static function parseComponents(Input $input, string $key, string $enum, string $label): array
    {
        $items = $input->array($key);
        if (null === $items || [] === $items) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('At least one %s is required.', $label));
        }

        $components = [];
        foreach ($items as $item) {
            $component = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $type = $component->string('type') ?? throw CouldNotDeserializeCommand::invalidPayload('Each component requires a non-empty "type".');
            $config = $component->array('config');
            if (null === $config && $component->has('config')) {
                throw CouldNotDeserializeCommand::invalidPayload('A component "config" must be an object.');
            }
            $components[] = [
                'type' => $enum::tryFrom($type) ?? throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid %s type "%s".', $label, $type)),
                'config' => $config ?? [],
            ];
        }

        return $components;
    }
}
