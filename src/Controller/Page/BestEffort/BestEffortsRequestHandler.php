<?php

declare(strict_types=1);

namespace App\Controller\Page\BestEffort;

use App\Application\Navigation\NavigationSection;
use App\Application\PageMetadata\PageMetadata;
use App\Application\PageRenderer;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\BestEffort\ActivityBestEffort;
use App\Domain\Activity\BestEffort\BestEffortChart;
use App\Domain\Activity\BestEffort\BestEffortPeriod;
use App\Domain\Activity\BestEffort\BestEffortsCalculator;
use App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes\FindBestEffortWorkoutTypes;
use App\Domain\Activity\WorkoutType;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Theme\Theme;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Http\Response\HtmlResponse;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Time\Clock\Clock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

#[AsController]
final readonly class BestEffortsRequestHandler
{
    public function __construct(
        private BestEffortsCalculator $bestEffortsCalculator,
        private ActivityRepository $activityRepository,
        private TranslatorInterface $translator,
        private Clock $clock,
        private Environment $twig,
        private Theme $theme,
        private PageRenderer $pageRenderer,
        private SettingsRepository $settingsRepository,
        private QueryBus $queryBus,
    ) {
    }

    #[Route(path: '/best-efforts', name: 'best_efforts', methods: ['GET'])]
    public function handle(Request $request): HtmlResponse
    {
        $workoutTypes = $this->queryBus->ask(new FindBestEffortWorkoutTypes())->getWorkoutTypes();
        $workoutType = WorkoutType::tryFrom((string) $request->query->get('workoutType'));
        if (!in_array($workoutType, $workoutTypes, true)) {
            $workoutType = null;
        }

        return $this->pageRenderer->render(
            cacheability: Cacheability::for(
                cacheKey: $workoutType instanceof WorkoutType ? sprintf('best-efforts.%s', $workoutType->value) : 'best-efforts',
                cacheTags: CacheTags::of(RootCacheTag::ACTIVITIES),
                ttl: $this->clock->now()->getDurationUntilMidnight(),
            ),
            render: fn (): string => $this->renderFor($workoutType),
            navigationSection: NavigationSection::BEST_EFFORTS,
            metadata: new PageMetadata(
                title: new TranslatableMessage('Best efforts'),
            ),
        );
    }

    private function renderFor(?WorkoutType $workoutType): string
    {
        $bestEfforts = $this->bestEffortsCalculator->calculate(workoutType: $workoutType);
        $bestEffortsCharts = [];
        $workoutTypesPerActivityType = [];
        $latestRecords = [];
        $unitSystem = $this->settingsRepository->appearance()->getUnitSystem();
        $activitiesPerActivityId = $this->activityRepository->findByIds($bestEfforts->getActivityIds())->keyByActivityId();

        foreach ($bestEfforts->getActivityTypes() as $activityType) {
            $workoutTypesPerActivityType[$activityType->value] = $this->queryBus->ask(
                new FindBestEffortWorkoutTypes(activityType: $activityType)
            )->getWorkoutTypes();
            $records = $bestEfforts->allFor(
                period: BestEffortPeriod::ALL_TIME,
                activityType: $activityType,
            );
            usort(
                $records,
                fn (ActivityBestEffort $a, ActivityBestEffort $b): int => $activitiesPerActivityId[(string) $b->getActivityId()]->getStartDate()
                    <=> $activitiesPerActivityId[(string) $a->getActivityId()]->getStartDate()
            );
            $latestRecordPerDistance = [];
            foreach ($records as $record) {
                $latestRecordPerDistance[$record->getDistanceInMeter()->toInt()] ??= $record;
            }
            $latestRecords[$activityType->value] = array_slice($latestRecordPerDistance, 0, 4);

            foreach (BestEffortPeriod::cases() as $bestEffortPeriod) {
                $bestEffortsCharts[$activityType->value][$bestEffortPeriod->value] = Json::encode(
                    BestEffortChart::create(
                        activityType: $activityType,
                        period: $bestEffortPeriod,
                        bestEfforts: $bestEfforts,
                        translator: $this->translator,
                        theme: $this->theme,
                        unitSystem: $unitSystem,
                    )->build()
                );
            }
        }

        return $this->twig->load('html/best-efforts/best-efforts.html.twig')->render([
            'bestEffortsCharts' => $bestEffortsCharts,
            'bestEfforts' => $bestEfforts,
            'activitiesPerActivityId' => $activitiesPerActivityId,
            'latestRecords' => $latestRecords,
            'workoutType' => $workoutType,
            'workoutTypesPerActivityType' => $workoutTypesPerActivityType,
        ]);
    }
}
