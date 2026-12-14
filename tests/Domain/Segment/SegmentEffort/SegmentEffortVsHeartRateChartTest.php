<?php

declare(strict_types=1);

namespace App\Tests\Domain\Segment\SegmentEffort;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Segment\SegmentEffort\SegmentEfforts;
use App\Domain\Segment\SegmentEffort\SegmentEffortVsHeartRateChart;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\UnitSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

class SegmentEffortVsHeartRateChartTest extends TestCase
{
    #[DataProvider('provideRunPaces')]
    public function testItShowsTheRunPaceInTheUnitSystem(UnitSystem $unitSystem, string $expectedPace): void
    {
        $chart = SegmentEffortVsHeartRateChart::create(
            segmentEfforts: SegmentEfforts::fromArray([
                SegmentEffortBuilder::fromDefaults()
                    ->withDistance(Kilometer::from(1))
                    ->withElapsedTimeInSeconds(405)
                    ->withAverageHeartRate(150)
                    ->build(),
            ]),
            sportType: SportType::RUN,
            unitSystem: $unitSystem,
            translator: new IdentityTranslator(),
        )->build();

        $this->assertStringContainsString(
            $expectedPace,
            $chart['series'][0]['data'][0]['tooltip'],
        );
    }

    /**
     * @return array<string, array{UnitSystem, string}>
     */
    public static function provideRunPaces(): array
    {
        return [
            'metric' => [UnitSystem::METRIC, 'Pace: <strong>06:45</strong> /km'],
            'imperial' => [UnitSystem::IMPERIAL, 'Pace: <strong>10:52</strong> /mi'],
        ];
    }
}
