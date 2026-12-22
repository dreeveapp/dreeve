<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\AutomationCounterSession;
use App\Domain\Automation\Counter\AutomationCounterTokenProvider;
use App\Infrastructure\Tokenizer\TokenDefinition;
use App\Infrastructure\Tokenizer\Tokenizer;
use App\Infrastructure\Tokenizer\TokenizerContext;
use PHPUnit\Framework\TestCase;

final class AutomationCounterTokenProviderTest extends TestCase
{
    public function testGetTokenDefinitionsListsEveryCounter(): void
    {
        $counters = [
            AutomationCounter::fromState(AutomationCounterId::fromString('counter-123'), 'Weekend Ride', 0),
            AutomationCounter::fromState(AutomationCounterId::fromString('counter-456'), 'Easy Run', 10),
        ];
        $repository = $this->createMock(AutomationCounterRepository::class);
        $repository->expects($this->once())
            ->method('findAll')
            ->willReturn($counters);

        $definitions = (new AutomationCounterTokenProvider($repository))->getTokenDefinitions();

        $this->assertSame(
            ['[counter:Weekend Ride]', '[counter:Easy Run]'],
            array_map(
                static fn (TokenDefinition $definition): string => $definition->getExampleTokenString(),
                $definitions,
            ),
        );
    }

    public function testRepeatedReferencesUseTheSameIncrementedValue(): void
    {
        $id = AutomationCounterId::fromString('counter-123');
        $counter = AutomationCounter::fromState($id, 'Weekend Ride', 0);
        $repository = $this->createMock(AutomationCounterRepository::class);
        $repository->method('findAll')->willReturn([$counter]);
        $repository->expects($this->exactly(2))
            ->method('findByName')
            ->with('Weekend Ride')
            ->willReturn($counter);
        $repository->expects($this->once())
            ->method('incrementAndGetNextValue')
            ->with($id)
            ->willReturn(1);

        $tokenizer = new Tokenizer([new AutomationCounterTokenProvider($repository)]);
        $context = TokenizerContext::empty()
            ->with(new AutomationCounterSession($repository, persistIncrements: true));

        $this->assertSame(
            'Trip 1 / 1',
            $tokenizer->replace('Trip [counter:Weekend Ride] / [counter:Weekend Ride]', $context),
        );

        $this->assertSame(
            ['[counter:123]'],
            $tokenizer->findInvalidTokens('[counter:123]'),
        );
    }
}
