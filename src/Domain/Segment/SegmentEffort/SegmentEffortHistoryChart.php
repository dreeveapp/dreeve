<?php

namespace App\Domain\Segment\SegmentEffort;

use App\Domain\Activity\Math;
use App\Infrastructure\ECharts\EChartsCallback;

final readonly class SegmentEffortHistoryChart
{
    private function __construct(
        private SegmentEfforts $segmentEfforts,
    ) {
    }

    public static function create(
        SegmentEfforts $segmentEfforts,
    ): self {
        return new self($segmentEfforts);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $data = [];
        $elapsedTimes = [];
        foreach ($this->segmentEfforts as $segmentEffort) {
            $data[] = [$segmentEffort->getStartDateTime()->format('Y-m-d'), $segmentEffort->getElapsedTimeInSeconds()];
            $elapsedTimes[] = $segmentEffort->getElapsedTimeInSeconds();
        }

        $minYAxisValue = null;
        $maxYAxisValue = null;
        if ([] !== $elapsedTimes) {
            $lowerElapsedTime = Math::percentile($elapsedTimes, 2);
            $upperElapsedTime = Math::percentile($elapsedTimes, 98);
            $margin = max(1, ($upperElapsedTime - $lowerElapsedTime) * 0.1);
            $minYAxisValue = max(0, floor(($lowerElapsedTime - $margin) / 5) * 5);
            $maxYAxisValue = ceil(($upperElapsedTime + $margin) / 5) * 5;
        }

        return [
            'animation' => false,
            'grid' => [
                'top' => '30px',
                'left' => '10px',
                'right' => '10px',
                'bottom' => '50px',
                'containLabel' => true,
            ],
            'tooltip' => [
                'show' => true,
                'trigger' => 'axis',
                'valueFormatter' => EChartsCallback::formatSecondsTrimZero(),
            ],
            'xAxis' => [
                [
                    'type' => 'time',
                    'boundaryGap' => false,
                    'axisTick' => [
                        'show' => false,
                    ],
                    'axisLabel' => [
                        'formatter' => [
                            'year' => '{yyyy}',
                            'month' => '{MMM}',
                            'day' => '{d}',
                            'hour' => '{HH}:{mm}',
                            'minute' => '{HH}:{mm}',
                            'second' => '{HH}:{mm}:{ss}',
                            'millisecond' => '{hh}:{mm}:{ss} {SSS}',
                            'none' => '{yyyy}-{MM}-{dd}',
                        ],
                    ],
                ],
            ],
            'yAxis' => [
                [
                    'type' => 'value',
                    'min' => $minYAxisValue,
                    'max' => $maxYAxisValue,
                    'axisLabel' => [
                        'formatter' => EChartsCallback::formatSecondsTrimZero(),
                    ],
                ],
            ],
            'series' => [
                [
                    'color' => [
                        '#E34902',
                    ],
                    'type' => 'scatter',
                    'symbolSize' => 6,
                    'itemStyle' => [
                        'opacity' => 0.4,
                    ],
                    'data' => $data,
                ],
            ],
            'toolbox' => [
                'show' => true,
                'feature' => [
                    'restore' => [
                        'show' => true,
                    ],
                ],
            ],
            'dataZoom' => [
                [
                    'type' => 'slider',
                    'startValue' => $this->segmentEfforts->getFirst()?->getStartDateTime()->modify('-1 year')->format('Y-m-d'),
                    'end' => 100,
                    'brushSelect' => true,
                    'zoomLock' => false,
                    'zoomOnMouseWheel' => false,
                    'labelFormatter' => '',
                ],
            ],
        ];
    }
}
