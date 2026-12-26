<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget;

use App\Domain\Activity\ActivityTypeRepository;
use App\Domain\Activity\FindFirstActivityStartDate\FindFirstActivityStartDate;
use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\StatsContext;
use App\Domain\Dashboard\Widget\YearlyStats\FindYearlyStats\FindYearlyStats;
use App\Domain\Dashboard\Widget\YearlyStats\FindYearlyStatsPerDay\FindYearlyStatsPerDay;
use App\Domain\Dashboard\Widget\YearlyStats\YearlyStatistics;
use App\Domain\Dashboard\Widget\YearlyStats\YearlyStatisticsChart;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Infrastructure\ValueObject\Time\Year;
use App\Infrastructure\ValueObject\Time\Years;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class YearlyStatsWidget implements Widget, DependsOnCurrentDay
{
    public function __construct(
        private ActivityTypeRepository $activityTypeRepository,
        private QueryBus $queryBus,
        private SettingsRepository $settingsRepository,
        private WidgetRenderer $widgetRenderer,
        private TranslatorInterface $translator,
    ) {
    }

    public function getLabel(): string
    {
        return $this->translator->trans('Yearly stats');
    }

    public function getAdminLabel(): string
    {
        return $this->getLabel();
    }

    public function getTemplateName(): string
    {
        return 'widget--yearly-stats';
    }

    public function getCacheTags(): CacheTags
    {
        return CacheTags::of(RootCacheTag::ACTIVITIES);
    }

    public function getDefaultConfiguration(): WidgetConfiguration
    {
        return WidgetConfiguration::empty()
            ->add('yearsToDisplay', 10)
            ->add('metricsDisplayOrder', array_map(fn (StatsContext $context): string => $context->value, StatsContext::defaultSortingOrder()));
    }

    public function guardValidConfiguration(WidgetConfiguration $configuration): void
    {
        if (!$configuration->exists('yearsToDisplay')) {
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" is required for YearlyDistancesWidget.');
        }
        if (!is_int($configuration->get('yearsToDisplay'))) {
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" must be an integer.');
        }
        if ($configuration->get('yearsToDisplay') < 1) {
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" must be set to a value of 1 or greater.');
        }
        if (!$configuration->exists('metricsDisplayOrder')) {
            throw new InvalidDashboardLayout('Configuration item "metricsDisplayOrder" is required for YearlyDistancesWidget.');
        }
        if (!is_array($configuration->get('metricsDisplayOrder'))) {
            throw new InvalidDashboardLayout('Configuration item "metricsDisplayOrder" must be an array.');
        }
        if (3 !== count(array_unique($configuration->get('metricsDisplayOrder')))) {
            throw new InvalidDashboardLayout('Configuration item "metricsDisplayOrder" must contain all 3 metrics.');
        }
        foreach ($configuration->get('metricsDisplayOrder') as $metricDisplayOrder) {
            if (!StatsContext::tryFrom($metricDisplayOrder)) {
                throw new InvalidDashboardLayout(sprintf('Configuration item "metricsDisplayOrder" contains invalid value "%s".', $metricDisplayOrder));
            }
        }
    }

    public function render(DashboardWidgetId $dashboardWidgetId, SerializableDateTime $now, WidgetConfiguration $configuration): string
    {
        $yearlyStatChartsPerContext = [];
        $yearlyStatistics = [];
        $yearsToDisplay = $configuration->get('yearsToDisplay');
        assert(is_int($yearsToDisplay));

        $firstYearToDisplay = $now->startOfYear()->subYears($yearsToDisplay - 1);
        $firstActivityStartDate = $this->queryBus->ask(new FindFirstActivityStartDate())->getStartDate();
        $allYears = Years::create(
            startDate: $firstActivityStartDate->isAfter($firstYearToDisplay) ? $firstActivityStartDate : $firstYearToDisplay,
            endDate: $now
        );

        $yearlyStats = $this->queryBus->ask(new FindYearlyStats());
        $yearlyStatsPerDay = $this->queryBus->ask(new FindYearlyStatsPerDay(from: $firstYearToDisplay));

        foreach ($this->activityTypeRepository->findAll() as $activityType) {
            $uniqueYears = $yearlyStats->getUniqueYearsFor($activityType)->filter(
                static fn (Year $year): bool => $year->toInt() >= $firstYearToDisplay->getYear(),
            );
            if ($uniqueYears->isEmpty()) {
                continue;
            }

            foreach (StatsContext::cases() as $yearlyStatsContext) {
                if (in_array($yearlyStatsContext, [StatsContext::DISTANCE, StatsContext::ELEVATION], true) && !$activityType->supportsDistanceAndElevation()) {
                    continue;
                }

                $yearlyStatChartsPerContext[$yearlyStatsContext->value][$activityType->value] = Json::encode(
                    YearlyStatisticsChart::create(
                        yearStats: $yearlyStatsPerDay,
                        uniqueYears: $uniqueYears,
                        activityType: $activityType,
                        context: $yearlyStatsContext,
                        unitSystem: $this->settingsRepository->appearance()->getUnitSystem(),
                        translator: $this->translator,
                        now: $now,
                    )->build()
                );
            }

            $yearlyStatistics[$activityType->value] = YearlyStatistics::create(
                yearlyStats: $yearlyStats,
                activityType: $activityType,
                years: $allYears
            );
        }
        /** @var string[] $metricsDisplayOrder */
        $metricsDisplayOrder = $configuration->get('metricsDisplayOrder');

        return $this->widgetRenderer->render($this, $configuration, [
            'uniqueId' => $dashboardWidgetId->toHtmlIdSuffix(),
            'yearlyStatsChartsPerContext' => $yearlyStatChartsPerContext,
            'yearlyStatistics' => $yearlyStatistics,
            'metricsDisplayOrder' => array_map(
                StatsContext::from(...),
                $metricsDisplayOrder,
            ),
        ]);
    }
}
