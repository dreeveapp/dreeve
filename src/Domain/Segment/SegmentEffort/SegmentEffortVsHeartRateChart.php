<?php

namespace App\Domain\Segment\SegmentEffort;

use App\Domain\Activity\Math;
use App\Domain\Activity\SportType\SportType;
use App\Infrastructure\ECharts\EChartsCallback;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\SecPer100Meter;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SegmentEffortVsHeartRateChart
{
    use ProvideTimeFormats;

    /** @var array{int, int, int} */
    private const array COLOR_OLDEST = [212, 212, 212];
    /** @var array{int, int, int} */
    private const array COLOR_RECENT = [227, 73, 2];

    private function __construct(
        private SegmentEfforts $segmentEfforts,
        private SportType $sportType,
        private UnitSystem $unitSystem,
        private TranslatorInterface $translator,
    ) {
    }

    public static function create(
        SegmentEfforts $segmentEfforts,
        SportType $sportType,
        UnitSystem $unitSystem,
        TranslatorInterface $translator,
    ): self {
        return new self(
            segmentEfforts: $segmentEfforts,
            sportType: $sportType,
            unitSystem: $unitSystem,
            translator: $translator
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $effortsWithHeartRate = $this->segmentEfforts->filter(
            fn (SegmentEffort $effort): bool => null !== $effort->getAverageHeartRate(),
        );

        if ($effortsWithHeartRate->isEmpty()) {
            return [];
        }

        $count = count($effortsWithHeartRate);
        $elapsedTimes = $effortsWithHeartRate->map(static fn (SegmentEffort $effort): float => $effort->getElapsedTimeInSeconds());
        $lowerElapsedTime = Math::percentile($elapsedTimes, 2);
        $upperElapsedTime = Math::percentile($elapsedTimes, 98);
        $margin = max(1, ($upperElapsedTime - $lowerElapsedTime) * 0.1);
        $minHeartRate = PHP_INT_MAX;
        $maxHeartRate = PHP_INT_MIN;

        $preference = $this->sportType->getVelocityDisplayPreference();
        $velocityLabel = $preference instanceof SecPer100Meter || $preference instanceof SecPerKm
            ? $this->translator->trans('Pace')
            : $this->translator->trans('Speed');
        $velocityUnit = match (true) {
            $preference instanceof SecPer100Meter => '/100m',
            $preference instanceof SecPerKm => $this->unitSystem->paceSymbol(),
            default => $this->sportType->getVelocityUnit()->speedSymbol($this->unitSystem),
        };

        $data = [];
        foreach ($effortsWithHeartRate as $index => $effort) {
            $velocity = match (true) {
                $preference instanceof SecPer100Meter => $this->formatDurationAsPaddedClock((int) round($effort->getPaceInSecPer100Meter()->toFloat())),
                $preference instanceof SecPerKm => $this->formatDurationAsPaddedClock((int) round($effort->getPaceInSecPerKm()->toFloat())),
                default => (string) round($this->sportType->getVelocityUnit()->toSpeed($effort->getAverageSpeed())->toUnitSystem($this->unitSystem)->toFloat(), 1),
            };
            $heartRate = $effort->getAverageHeartRate();

            $elapsedTime = $effort->getElapsedTimeInSeconds();
            $minHeartRate = min($minHeartRate, $heartRate);
            $maxHeartRate = max($maxHeartRate, $heartRate);

            $ratio = $count > 1 ? 1 - $index / ($count - 1) : 1.0;

            $data[] = [
                'value' => [$heartRate, $elapsedTime],
                'tooltip' => sprintf(
                    '%s<br/>%s: <strong>%d</strong> bpm<br/>%s: <strong>%s</strong> %s<br/>%s: <strong>%s</strong>',
                    $effort->getStartDateTime()->format('Y-m-d'),
                    htmlspecialchars($this->translator->trans('Heart rate')),
                    $heartRate,
                    htmlspecialchars($velocityLabel),
                    $velocity,
                    htmlspecialchars($velocityUnit),
                    htmlspecialchars($this->translator->trans('Time')),
                    $this->formatDurationAsPaddedClock((int) $elapsedTime),
                ),
                'itemStyle' => [
                    'color' => $this->interpolateColor($ratio),
                ],
            ];
        }

        return [
            'animation' => false,
            'grid' => [
                'top' => '30px',
                'left' => '10px',
                'right' => '30px',
                'bottom' => '50px',
                'containLabel' => true,
            ],
            'tooltip' => [
                'show' => true,
                'trigger' => 'item',
                'formatter' => EChartsCallback::formatDataTooltip(),
            ],
            'xAxis' => [
                [
                    'type' => 'value',
                    'name' => $this->translator->trans('Heart rate'),
                    'nameLocation' => 'middle',
                    'nameGap' => 25,
                    'min' => max(0, floor($minHeartRate / 5) * 5),
                    'max' => ceil($maxHeartRate / 5) * 5,
                ],
            ],
            'yAxis' => [
                [
                    'type' => 'value',
                    'min' => max(0, floor(($lowerElapsedTime - $margin) / 5) * 5),
                    'max' => ceil(($upperElapsedTime + $margin) / 5) * 5,
                    'axisLabel' => [
                        'formatter' => EChartsCallback::formatSecondsTrimZero(),
                    ],
                ],
            ],
            'visualMap' => [
                'show' => true,
                'type' => 'continuous',
                'seriesIndex' => -1,
                'min' => 0,
                'max' => 1,
                'text' => [
                    $this->translator->trans('Recent effort'),
                    $this->translator->trans('Older effort'),
                ],
                'calculable' => false,
                'hoverLink' => false,
                'orient' => 'horizontal',
                'left' => 'center',
                'bottom' => '0',
                'itemWidth' => 12,
                'itemHeight' => 100,
                'inRange' => [
                    'color' => ['#d4d4d4', '#E34902'],
                ],
                'textStyle' => [
                    'fontSize' => 11,
                ],
            ],
            'series' => [
                [
                    'type' => 'scatter',
                    'symbolSize' => 6,
                    'itemStyle' => [
                        'opacity' => 0.4,
                    ],
                    'data' => $data,
                    'encode' => [
                        'x' => 0,
                        'y' => 1,
                    ],
                ],
            ],
            'toolbox' => [
                'show' => true,
                'feature' => [
                    'dataZoom' => [
                        'yAxisIndex' => 'none',
                    ],
                    'restore' => [
                        'show' => true,
                    ],
                ],
            ],
            'dataZoom' => [
                ['type' => 'inside', 'zoomOnMouseWheel' => false, 'minValueSpan' => 1, 'xAxisIndex' => 0],
                ['type' => 'inside', 'zoomOnMouseWheel' => false, 'minValueSpan' => 1, 'yAxisIndex' => 0],
            ],
        ];
    }

    private function interpolateColor(float $ratio): string
    {
        $r = (int) round(self::COLOR_OLDEST[0] + (self::COLOR_RECENT[0] - self::COLOR_OLDEST[0]) * $ratio);
        $g = (int) round(self::COLOR_OLDEST[1] + (self::COLOR_RECENT[1] - self::COLOR_OLDEST[1]) * $ratio);
        $b = (int) round(self::COLOR_OLDEST[2] + (self::COLOR_RECENT[2] - self::COLOR_OLDEST[2]) * $ratio);

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
