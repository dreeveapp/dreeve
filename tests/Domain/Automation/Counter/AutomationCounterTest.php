<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use PHPUnit\Framework\TestCase;

final class AutomationCounterTest extends TestCase
{
    public function testItAllowsLettersNumbersSpacesAndConfiguredSpecialCharactersInNames(): void
    {
        $counter = AutomationCounter::create(
            AutomationCounterId::fromString('counter-123'),
            'Café Ride_2-$#@',
            0,
        );

        $this->assertSame('Café Ride_2-$#@', $counter->getName());
    }

    public function testItRejectsNamesWithOtherSpecialCharacters(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'Counter names may only contain letters, numbers, spaces, and the characters -, _, $, #, and @.',
        ));

        AutomationCounter::create(
            AutomationCounterId::fromString('counter-123'),
            'Weekend Ride!',
            0,
        );
    }
}
