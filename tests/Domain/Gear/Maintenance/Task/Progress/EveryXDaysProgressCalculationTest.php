<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gear\Maintenance\Task\Progress;

use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Gear\GearId;
use App\Domain\Gear\Maintenance\Installation\UsageWindow;
use App\Domain\Gear\Maintenance\Installation\UsageWindows;
use App\Domain\Gear\Maintenance\Task\IntervalUnit;
use App\Domain\Gear\Maintenance\Task\Progress\EveryXDaysProgressCalculation;
use App\Domain\Gear\Maintenance\Task\Progress\MaintenanceTaskProgress;
use App\Domain\Gear\Maintenance\Task\Progress\ProgressCalculationContext;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use Symfony\Contracts\Translation\TranslatorInterface;

class EveryXDaysProgressCalculationTest extends ContainerTestCase
{
    private EveryXDaysProgressCalculation $calculation;

    public function testCalculate(): void
    {
        $this->assertEquals(
            MaintenanceTaskProgress::from(
                elapsed: 2,
                interval: 4,
                elapsedDescription: '2 days',
                remainingDescription: '2 days',
            ),
            $this->calculation->calculate(
                ProgressCalculationContext::from(
                    usageWindows: UsageWindows::fromArray([UsageWindow::create(gearId: GearId::fromUnprefixed('test'), from: null, until: null, sportTypes: SportTypes::empty())]),
                    lastTaggedOn: SerializableDateTime::fromString('2025-01-03'),
                    intervalUnit: IntervalUnit::EVERY_X_DAYS,
                    intervalValue: 4,
                )
            )
        );
    }

    public function testCalculateCountsFromTheEarliestInstallationWhenNeverTagged(): void
    {
        $this->assertEquals(
            MaintenanceTaskProgress::from(
                elapsed: 3,
                interval: 4,
                elapsedDescription: '3 days',
                remainingDescription: '1 days',
            ),
            $this->calculation->calculate(
                ProgressCalculationContext::from(
                    usageWindows: UsageWindows::fromArray([
                        UsageWindow::create(gearId: GearId::fromUnprefixed('test'), from: SerializableDateTime::fromString('2024-12-30'), until: null, sportTypes: SportTypes::empty()),
                        UsageWindow::create(gearId: GearId::fromUnprefixed('other'), from: SerializableDateTime::fromString('2024-12-29'), until: SerializableDateTime::fromString('2024-12-30'), sportTypes: SportTypes::empty()),
                    ]),
                    lastTaggedOn: null,
                    intervalUnit: IntervalUnit::EVERY_X_DAYS,
                    intervalValue: 4,
                )
            )
        );
    }

    public function testCalculateWhenNeverTaggedAndTheInstallationIsNotDated(): void
    {
        $this->assertNull($this->calculation->calculate(
            ProgressCalculationContext::from(
                usageWindows: UsageWindows::fromArray([UsageWindow::create(gearId: GearId::fromUnprefixed('test'), from: null, until: null, sportTypes: SportTypes::empty())]),
                lastTaggedOn: null,
                intervalUnit: IntervalUnit::EVERY_X_DAYS,
                intervalValue: 4,
            )
        ));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->calculation = new EveryXDaysProgressCalculation(
            $this->getContainer()->get(TranslatorInterface::class),
            PausedClock::on(SerializableDateTime::fromString('2025-01-01'))
        );
    }
}
