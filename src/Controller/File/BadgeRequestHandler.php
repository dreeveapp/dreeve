<?php

declare(strict_types=1);

namespace App\Controller\File;

use App\Application\PageMetadata\OpenGraphImageTheme;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityTotals;
use App\Domain\Activity\BestEffort\BestEffortPeriod;
use App\Domain\Activity\BestEffort\BestEffortsCalculator;
use App\Domain\Activity\FindActivityTotals\FindActivityTotals;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\CacheableRenderer;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Http\Response\CachePolicy;
use App\Infrastructure\Http\Response\SvgResponse;
use App\Infrastructure\Time\Clock\Clock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

#[AsController]
final readonly class BadgeRequestHandler
{
    private const int NUMBER_OF_MOST_RECENT_ACTIVITIES = 5;

    public function __construct(
        private SettingsRepository $settingsRepository,
        private ActivityRepository $activityRepository,
        private BestEffortsCalculator $bestEffortsCalculator,
        private QueryBus $queryBus,
        private TranslatorInterface $translator,
        private Clock $clock,
        private CacheableRenderer $cacheableRenderer,
        private Environment $twig,
    ) {
    }

    #[Route(path: '/badge/dreeve.svg', name: 'badge_dreeve', methods: ['GET'])]
    public function dreeve(Request $request): SvgResponse
    {
        $theme = OpenGraphImageTheme::tryFrom((string) $request->query->get('theme')) ?? OpenGraphImageTheme::LIGHT;

        $render = $this->cacheableRenderer->render(
            cacheability: Cacheability::for(
                cacheKey: OpenGraphImageTheme::DARK === $theme ? 'badge.dreeve.dark' : 'badge.dreeve',
                cacheTags: CacheTags::of(RootCacheTag::ACTIVITIES, RootCacheTag::SETTINGS_GENERAL),
            ),
            render: fn (): string => $this->twig->load('svg/badge/svg-dreeve-badge.html.twig')->render([
                'theme' => $theme,
                'athlete' => $this->settingsRepository->general()->getAthlete(),
                'activities' => $this->activityRepository->findMostRecent(self::NUMBER_OF_MOST_RECENT_ACTIVITIES),
                'activityTotals' => ActivityTotals::create(
                    totals: $this->queryBus->ask(new FindActivityTotals()),
                    now: $this->clock->now(),
                    translator: $this->translator,
                ),
            ]),
        );

        return CachePolicy::private()->noStore()->applyTo(
            new SvgResponse($render->getContent() ?? '', headers: $render->getCacheHeaders()),
        );
    }

    #[Route(path: '/badge/pb/{sportType}.svg', name: 'badge_personal_best', requirements: ['sportType' => '[a-z0-9\-]+'], methods: ['GET'])]
    public function personalBest(Request $request, string $sportType): SvgResponse
    {
        $theme = OpenGraphImageTheme::tryFrom((string) $request->query->get('theme')) ?? OpenGraphImageTheme::LIGHT;
        $bestEfforts = $this->bestEffortsCalculator->calculate();

        $sportTypeWithBestEfforts = $bestEfforts->getAllSportTypesFor(BestEffortPeriod::ALL_TIME)->find(
            fn (SportType $sportTypeWithBestEfforts): bool => strtolower($sportTypeWithBestEfforts->value) === $sportType,
        );
        if (!$sportTypeWithBestEfforts instanceof SportType) {
            throw new NotFoundHttpException('Not found');
        }

        $render = $this->cacheableRenderer->render(
            cacheability: Cacheability::for(
                cacheKey: sprintf('badge.pb.%s%s', $sportType, OpenGraphImageTheme::DARK === $theme ? '.dark' : ''),
                cacheTags: CacheTags::of(RootCacheTag::ACTIVITIES),
            ),
            render: fn (): string => $this->twig->load('svg/badge/svg-pb-badge.html.twig')->render([
                'theme' => $theme,
                'sportType' => $sportTypeWithBestEfforts,
                'period' => BestEffortPeriod::ALL_TIME,
                'bestEfforts' => $bestEfforts,
            ]),
        );

        return CachePolicy::private()->noStore()->applyTo(
            new SvgResponse($render->getContent() ?? '', headers: $render->getCacheHeaders()),
        );
    }
}
