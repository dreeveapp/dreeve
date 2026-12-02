<?php

declare(strict_types=1);

namespace App\Tests\Domain\Import\FileParser\Fit;

use App\Domain\Import\FileParser\Fit\FitNikeSession;
use PHPUnit\Framework\TestCase;

class FitNikeSessionTest extends TestCase
{
    private const array NIKE_SESSION = [
        'total_timer_time' => 1085,
        'total_distance' => 3499.98,
        'avg_speed' => 11.606,
        'enhanced_avg_speed' => 11.606,
        'max_speed' => 18.356,
        'enhanced_max_speed' => 18.356,
        'avg_cadence' => 140,
        'max_cadence' => 180,
        'total_cycles' => 1270,
    ];

    public function testFromMessageFixesSpeedAndCadence(): void
    {
        $session = FitNikeSession::fromMessage(self::NIKE_SESSION)->toArray();

        $this->assertEqualsWithDelta(3.224, $session['avg_speed'], 0.001);
        $this->assertEqualsWithDelta(3.224, $session['enhanced_avg_speed'], 0.001);
        $this->assertEqualsWithDelta(5.099, $session['max_speed'], 0.001);
        $this->assertEqualsWithDelta(5.099, $session['enhanced_max_speed'], 0.001);
        $this->assertSame(70.0, $session['avg_cadence']);
        $this->assertSame(90.0, $session['max_cadence']);
    }

    public function testFromMessageKeepsValuesThatAreAlreadyInTheRightUnit(): void
    {
        $session = [
            ...self::NIKE_SESSION,
            'avg_speed' => 3.224,
            'enhanced_avg_speed' => 3.224,
            'max_speed' => 5.099,
            'enhanced_max_speed' => 5.099,
            'avg_cadence' => 70,
            'max_cadence' => 90,
        ];

        $this->assertSame($session, FitNikeSession::fromMessage($session)->toArray());
    }

    public function testFromMessageFixesEachMetricIndependently(): void
    {
        $session = FitNikeSession::fromMessage([...self::NIKE_SESSION, 'avg_cadence' => 70, 'max_cadence' => 90])->toArray();

        $this->assertEqualsWithDelta(3.224, $session['avg_speed'], 0.001);
        $this->assertSame(70, $session['avg_cadence']);
        $this->assertSame(90, $session['max_cadence']);
    }

    public function testFromMessageLeavesSessionUntouchedWithoutReferenceValues(): void
    {
        $session = self::NIKE_SESSION;
        unset($session['total_distance'], $session['total_cycles']);

        $this->assertSame($session, FitNikeSession::fromMessage($session)->toArray());
        $this->assertSame([...self::NIKE_SESSION, 'total_timer_time' => 0], FitNikeSession::fromMessage([...self::NIKE_SESSION, 'total_timer_time' => 0])->toArray());
    }
}
