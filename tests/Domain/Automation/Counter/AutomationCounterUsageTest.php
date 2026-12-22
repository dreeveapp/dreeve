<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Action\ActionType;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredAction;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredActions;
use App\Domain\Automation\AutomationRuleRepository;
use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterUsage;
use App\Domain\Automation\RuleConfiguration;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Automation\AutomationRuleBuilder;

final class AutomationCounterUsageTest extends ContainerTestCase
{
    public function testItDetectsCounterReferencesByName(): void
    {
        $this->getContainer()->get(AutomationRuleRepository::class)->add(
            AutomationRuleBuilder::fromDefaults()
                ->withActions(ConfiguredActions::fromArray([
                    new ConfiguredAction(
                        ActionType::SET_NAME,
                        RuleConfiguration::fromConfig(['name' => 'Ride [counter:Weekend Ride]']),
                    ),
                ]))
                ->build(),
        );

        $counter = AutomationCounter::create(
            AutomationCounterId::fromString('counter-123'),
            'Weekend Ride',
            0,
        );

        $this->assertTrue($this->getContainer()->get(AutomationCounterUsage::class)->isUsed($counter));
    }
}
