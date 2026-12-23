<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection;

use App\Domain\Activity\Activities;
use App\Domain\Integration\Weather\OpenMeteo\Weather;
use App\Infrastructure\ECharts\EChartsCallback;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Time\Format\DateFormat;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class RaceHistoryChart
{
    private function __construct(
        private Activities $activities,
        private TranslatorInterface $translator,
        private UnitSystem $unitSystem,
        private DateFormat $dateFormat,
    ) {
    }

    public static function create(
        Activities $activities,
        TranslatorInterface $translator,
        UnitSystem $unitSystem,
        DateFormat $dateFormat,
    ): self {
        return new self(
            activities: $activities,
            translator: $translator,
            unitSystem: $unitSystem,
            dateFormat: $dateFormat,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $raceTimeName = $this->translator->trans('Race time');
        $heartRateName = $this->translator->trans('Average heart rate');
        $temperatureName = $this->translator->trans('Temperature');

        $raceTimes = [];
        $heartRates = [];
        $temperatures = [];
        foreach ($this->activities as $activity) {
            $date = $activity->getStartDate()->format('Y-m-d');
            $formattedDate = $activity->getStartDate()->translatedFormat((string) $this->dateFormat);

            $raceTimes[] = [
                'value' => [$date, $activity->getElapsedTimeInSeconds()],
                'date' => $formattedDate,
                'tooltip' => sprintf('%s: <strong>%s</strong>', htmlspecialchars($raceTimeName), $activity->getElapsedTimeFormatted()),
            ];

            if (null !== $heartRate = $activity->getAverageHeartRate()) {
                $heartRates[] = [
                    'value' => [$date, $heartRate],
                    'date' => $formattedDate,
                    'tooltip' => sprintf('%s: <strong>%d bpm</strong>', htmlspecialchars($heartRateName), $heartRate),
                ];
            }

            if (($weather = $activity->getWeather()) instanceof Weather) {
                $temperature = $weather->getTemperatureInCelsius()->toUnitSystem($this->unitSystem);
                $roundedTemperature = (int) round($temperature->toFloat());
                $temperatures[] = [
                    'value' => [$date, $roundedTemperature],
                    'date' => $formattedDate,
                    'tooltip' => sprintf('%s: <strong>%d%s</strong>', htmlspecialchars($temperatureName), $roundedTemperature, $temperature->getSymbol()),
                ];
            }
        }

        $yAxis = [
            [
                'type' => 'value',
                'scale' => true,
                'axisLabel' => [
                    'formatter' => EChartsCallback::formatSecondsTrimZero(),
                ],
            ],
        ];
        $series = [
            [
                'name' => $raceTimeName,
                'type' => 'line',
                'symbolSize' => 8,
                'color' => '#5470c6',
                'yAxisIndex' => 0,
                'data' => $raceTimes,
            ],
        ];

        if ([] !== $heartRates) {
            $series[] = [
                'name' => $heartRateName,
                'type' => 'line',
                'symbolSize' => 8,
                'color' => '#ee6666',
                'yAxisIndex' => count($yAxis),
                'data' => $heartRates,
            ];
            $yAxis[] = [
                'type' => 'value',
                'scale' => true,
                'splitLine' => [
                    'show' => false,
                ],
                'axisLabel' => [
                    'formatter' => '{value} bpm',
                ],
            ];
        }

        $legend = [];
        if ([] !== $temperatures) {
            $series[] = [
                'name' => $temperatureName,
                'type' => 'line',
                'symbolSize' => 8,
                'color' => '#91cc75',
                'yAxisIndex' => count($yAxis),
                'data' => $temperatures,
            ];
            $yAxis[] = [
                'type' => 'value',
                'scale' => true,
                'show' => false,
            ];
            $legend['selected'] = [$temperatureName => false];
        }

        return [
            'animation' => false,
            'grid' => [
                'top' => '40px',
                'left' => '10px',
                'right' => '10px',
                'bottom' => '10px',
                'containLabel' => true,
            ],
            'tooltip' => [
                'show' => true,
                'trigger' => 'axis',
                'formatter' => EChartsCallback::formatDataTooltip(),
            ],
            'legend' => [
                'show' => count($series) > 1,
                ...$legend,
            ],
            'xAxis' => [
                [
                    'type' => 'time',
                    'boundaryGap' => false,
                    'minInterval' => 86_400_000,
                    'axisTick' => [
                        'show' => false,
                    ],
                    'axisLabel' => [
                        'formatter' => [
                            'year' => '{yyyy}',
                            'month' => '{MMM}',
                            'day' => '{d} {MMM}',
                            'hour' => '{HH}:{mm}',
                            'minute' => '{HH}:{mm}',
                            'second' => '{HH}:{mm}:{ss}',
                            'millisecond' => '{hh}:{mm}:{ss} {SSS}',
                            'none' => '{yyyy}-{MM}-{dd}',
                        ],
                    ],
                ],
            ],
            'yAxis' => $yAxis,
            'series' => $series,
        ];
    }
}
