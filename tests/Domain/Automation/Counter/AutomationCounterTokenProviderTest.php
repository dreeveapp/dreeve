<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\AutomationCounterSession;
use App\Domain\Automation\Counter\AutomationCounterTokenProvider;
use App\Infrastructure\Tokenizer\Tokenizer;
use App\Infrastructure\Tokenizer\TokenizerContext;
use PHPUnit\Framework\TestCase;

final class AutomationCounterTokenProviderTest extends TestCase
{
    public function testRepeatedReferencesUseTheSameIncrementedValue(): void
    {
        $id = AutomationCounterId::fromString('counter-123');
        $counter = AutomationCounter::fromState($id, 'Trips', 0);
        $repository = $this->createMock(AutomationCounterRepository::class);
        $repository->method('findAll')->willReturn([$counter]);
        $repository->expects($this->once())
            ->method('incrementAndGetNextValue')
            ->with($id)
            ->willReturn(1);

        $tokenizer = new Tokenizer([new AutomationCounterTokenProvider($repository)]);
        $context = TokenizerContext::empty()
            ->with(new AutomationCounterSession($repository, persistIncrements: true));

        $this->assertSame(
            'Trip 1 / 1',
            $tokenizer->replace('Trip [counter:123] / [counter:123]', $context),
        );
    }
}
