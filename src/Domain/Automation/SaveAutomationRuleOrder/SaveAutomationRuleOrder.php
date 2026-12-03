<?php

declare(strict_types=1);

namespace App\Domain\Automation\SaveAutomationRuleOrder;

use App\Domain\Automation\AutomationRuleId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;

#[SuppressesFlashMessage]
final readonly class SaveAutomationRuleOrder extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    /**
     * @param list<AutomationRuleId> $orderedIds
     */
    private function __construct(
        private array $orderedIds,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $order = $input->strings('order');
        if (null === $order || [] === $order) {
            throw CouldNotDeserializeCommand::invalidPayload('A non-empty "order" list is required.');
        }

        return new self(array_map(
            AutomationRuleId::fromString(...),
            $order,
        ));
    }

    /**
     * @return list<AutomationRuleId>
     */
    public function getOrderedIds(): array
    {
        return $this->orderedIds;
    }
}
