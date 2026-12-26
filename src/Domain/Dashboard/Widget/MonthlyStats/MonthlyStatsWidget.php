<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget\MonthlyStats;

use App\Domain\Activity\ActivityTypeRepository;
use App\Domain\Calendar\FindMonthlyStats\FindMonthlyStats;
use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\StatsContext;
use App\Domain\Dashboard\Widget\DependsOnCurrentDay;
use App\Domain\Dashboard\Widget\Widget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Domain\Dashboard\Widget\WidgetRenderer;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MonthlyStatsWidget implements Widget, DependsOnCurrentDay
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
        return $this->translator->trans('Monthly stats');
    }

    public function getAdminLabel(): string
    {
        return $this->getLabel();
    }

    public function getTemplateName(): string
    {
        return 'widget--monthly-stats';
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
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" is required for MonthlyStatsWidget.');
        }
        if (!is_int($configuration->get('yearsToDisplay'))) {
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" must be an integer.');
        }
        if ($configuration->get('yearsToDisplay') < 1) {
            throw new InvalidDashboardLayout('Configuration item "yearsToDisplay" must be set to a value of 1 or greater.');
        }
        if (!$configuration->exists('metricsDisplayOrder')) {
            throw new InvalidDashboardLayout('Configuration item "metricsDisplayOrder" is required for MonthlyStatsWidget.');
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
        $activityTypes = $this->activityTypeRepository->findAll();

        $monthlyStatChartsPerContext = [];
        $monthlyStats = $this->queryBus->ask(new FindMonthlyStats());

        $yearsToDisplay = $configuration->get('yearsToDisplay');
        assert(is_int($yearsToDisplay));
        foreach (StatsContext::cases() as $monthlyStatsContext) {
            foreach ($activityTypes as $activityType) {
                if (in_array($monthlyStatsContext, [StatsContext::DISTANCE, StatsContext::ELEVATION], true) && !$activityType->supportsDistanceAndElevation()) {
                    continue;
                }

                $monthlyStatChartsPerContext[$monthlyStatsContext->value][$activityType->value] = Json::encode(
                    MonthlyStatsChart::create(
                        activityType: $activityType,
                        monthlyStats: $monthlyStats,
                        context: $monthlyStatsContext,
                        unitSystem: $this->settingsRepository->appearance()->getUnitSystem(),
                        translator: $this->translator,
                        now: $now,
                        yearsToDisplay: $yearsToDisplay,
                    )->build()
                );
            }
        }

        /** @var string[] $metricsDisplayOrder */
        $metricsDisplayOrder = $configuration->get('metricsDisplayOrder');

        return $this->widgetRenderer->render($this, $configuration, [
            'uniqueId' => $dashboardWidgetId->toHtmlIdSuffix(),
            'monthlyStatsChartsPerContext' => $monthlyStatChartsPerContext,
            'metricsDisplayOrder' => array_map(
                StatsContext::from(...),
                $metricsDisplayOrder,
            ),
        ]);
    }
}
