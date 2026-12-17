<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget;

use App\Domain\Activity\FindFirstActivityStartDate\FindFirstActivityStartDate;
use App\Domain\Calendar\Months;
use App\Domain\Challenge\Consistency\ConsistencyChallengeCalculator;
use App\Domain\Challenge\Consistency\ConsistencyChallenges;
use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ChallengeConsistencyWidget implements Widget, HasWideConfigurationForm, DependsOnCurrentDay
{
    public function __construct(
        private TranslatorInterface $translator,
        private QueryBus $queryBus,
        private ConsistencyChallengeCalculator $consistencyChallengeCalculator,
        private WidgetRenderer $widgetRenderer,
    ) {
    }

    public function getLabel(): string
    {
        return $this->translator->trans('Challenge consistency');
    }

    public function getAdminLabel(): string
    {
        return $this->getLabel();
    }

    public function getTemplateName(): string
    {
        return 'widget--challenge-consistency';
    }

    public function getCacheTags(): CacheTags
    {
        return CacheTags::of(RootCacheTag::ACTIVITIES, RootCacheTag::CHALLENGES);
    }

    public function getDefaultConfiguration(): WidgetConfiguration
    {
        return WidgetConfiguration::empty()
            ->add('monthsToDisplay', 24)
            ->add('challenges', ConsistencyChallenges::getDefaultConfig());
    }

    public function guardValidConfiguration(WidgetConfiguration $configuration): void
    {
        if (!$configuration->exists('monthsToDisplay')) {
            throw new InvalidDashboardLayout('Configuration item "monthsToDisplay" is required for ChallengeConsistencyWidget.');
        }
        if (!is_int($configuration->get('monthsToDisplay'))) {
            throw new InvalidDashboardLayout('Configuration item "monthsToDisplay" must be an integer.');
        }
        if ($configuration->get('monthsToDisplay') < 1) {
            throw new InvalidDashboardLayout('Configuration item "monthsToDisplay" must be set to a value of 1 or greater.');
        }
        ConsistencyChallenges::fromConfig(Input::from($configuration->toArray()));
    }

    public function render(DashboardWidgetId $dashboardWidgetId, SerializableDateTime $now, WidgetConfiguration $configuration): string
    {
        /** @var int $monthsToDisplay */
        $monthsToDisplay = $configuration->get('monthsToDisplay');
        $firstActivityStartDate = $this->queryBus->ask(new FindFirstActivityStartDate())->getStartDate();
        $firstMonthToDisplay = $now->startOfMonth()->subMonths($monthsToDisplay - 1);
        $allMonths = Months::create(
            startDate: $firstActivityStartDate->isAfter($firstMonthToDisplay) ? $firstActivityStartDate : $firstMonthToDisplay,
            endDate: $now
        );
        $consistencyChallenges = ConsistencyChallenges::fromConfig(Input::from($configuration->toArray()));

        return $this->widgetRenderer->render($this, $configuration, [
            'allMonths' => $allMonths,
            'allConsistencyChallenges' => $consistencyChallenges,
            'calculatedConsistencyChallenges' => $this->consistencyChallengeCalculator->calculateFor(
                months: $allMonths,
                challenges: $consistencyChallenges
            ),
        ]);
    }
}
