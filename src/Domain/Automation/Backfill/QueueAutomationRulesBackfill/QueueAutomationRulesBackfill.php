<?php

declare(strict_types=1);

namespace App\Domain\Automation\Backfill\QueueAutomationRulesBackfill;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Automation\AutomationRuleId;
use App\Domain\Automation\AutomationRuleIds;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;

#[SuppressesFlashMessage]
final readonly class QueueAutomationRulesBackfill extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private AutomationRuleIds $automationRuleIds,
        private ActivityIds $activityIds,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        return new self(
            automationRuleIds: AutomationRuleIds::fromArray(array_map(
                AutomationRuleId::fromPrefixedOrUnprefixed(...),
                $input->strings('automationRuleIds') ?: throw CouldNotDeserializeCommand::invalidPayload('A non-empty "automationRuleIds" list is required.'),
            )),
            activityIds: ActivityIds::fromArray(array_map(
                ActivityId::fromPrefixedOrUnprefixed(...),
                $input->strings('activityIds') ?: throw CouldNotDeserializeCommand::invalidPayload('A non-empty "activityIds" list is required.'),
            )),
        );
    }

    public function getAutomationRuleIds(): AutomationRuleIds
    {
        return $this->automationRuleIds;
    }

    public function getActivityIds(): ActivityIds
    {
        return $this->activityIds;
    }
}
