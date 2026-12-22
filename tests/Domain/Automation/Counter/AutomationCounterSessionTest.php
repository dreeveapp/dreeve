<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\AutomationCounterSession;
use PHPUnit\Framework\TestCase;

final class AutomationCounterSessionTest extends TestCase
{
    public function testPersistentValueIsIncrementedOnlyOncePerSession(): void
    {
        $id = AutomationCounterId::fromString('counter-123');
        $repository = $this->createMock(AutomationCounterRepository::class);
        $repository->expects($this->once())
            ->method('incrementAndGetNextValue')
            ->with($id)
            ->willReturn(1);

        $session = new AutomationCounterSession($repository, persistIncrements: true);

        $this->assertSame('1', $session->resolve($id));
        $this->assertSame('1', $session->resolve($id));
    }

    public function testPreviewUsesTheNextValueWithoutPersistingAnIncrement(): void
    {
        $id = AutomationCounterId::fromString('counter-123');
        $repository = $this->createMock(AutomationCounterRepository::class);
        $repository->expects($this->once())
            ->method('find')
            ->with($id)
            ->willReturn(AutomationCounter::fromState($id, 'Trips', 7));
        $repository->expects($this->never())->method('incrementAndGetNextValue');

        $session = new AutomationCounterSession($repository, persistIncrements: false);

        $this->assertSame('8', $session->resolve($id));
        $this->assertSame('8', $session->resolve($id));
    }
}
