<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\DeleteAutomationRule;

use App\Domain\Automation\DeleteAutomationRule\DeleteAutomationRule;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DeleteAutomationRuleTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = DeleteAutomationRule::fromPayload(Input::from(['automationRuleId' => 'automationRule-42']));

        $this->assertSame('automationRule-42', (string) $command->getAutomationRuleId());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[TestWith([[]])]
    #[TestWith([['automationRuleId' => '   ']])]
    public function testThrowsOnInvalidPayload(array $payload): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('An "automationRuleId" is required.'));

        DeleteAutomationRule::fromPayload(Input::from($payload));
    }
}
