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

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);

        return new self(
            automationRuleIds: AutomationRuleIds::fromArray(array_map(
                AutomationRuleId::fromPrefixedOrUnprefixed(...),
                self::parseIdList(
                    input: $input,
                    key: 'automationRuleIds',
                ),
            )),
            activityIds: ActivityIds::fromArray(array_map(
                ActivityId::fromPrefixedOrUnprefixed(...),
                self::parseIdList(
                    input: $input,
                    key: 'activityIds',
                ),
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

    /**
     * @return list<string>
     */
    private static function parseIdList(Input $input, string $key): array
    {
        $ids = $input->array($key);
        if (null === $ids || [] === $ids || !array_is_list($ids)) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('A non-empty "%s" list is required.', $key));
        }

        $parsed = [];
        foreach ($ids as $id) {
            if (!is_string($id) || '' === trim($id)) {
                throw CouldNotDeserializeCommand::invalidPayload(sprintf('Each "%s" entry must be a non-empty string.', $key));
            }
            $parsed[] = trim($id);
        }

        return $parsed;
    }
}
