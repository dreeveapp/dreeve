<?php

declare(strict_types=1);

namespace App\Controller\Page\Activity\Collection;

use App\Application\Navigation\NavigationSection;
use App\Application\PageMetadata\PageMetadata;
use App\Application\PageRenderer;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionsWithActivities;
use App\Domain\Activity\Collection\ActivityCollectionWithActivities;
use App\Domain\Activity\RealWorldMap;
use App\Domain\Media\MediaItemRepository;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\Context\AuthenticatedCacheContext;
use App\Infrastructure\Cache\Context\CacheContexts;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\Http\Response\HtmlResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

#[AsController]
final readonly class ActivityCollectionsRequestHandler
{
    public function __construct(
        private ActivityCollectionRepository $activityCollectionRepository,
        private ActivityRepository $activityRepository,
        private Environment $twig,
        private PageRenderer $pageRenderer,
        private MediaItemRepository $mediaItemRepository,
    ) {
    }

    #[Route(path: '/collections', name: 'activity_collections', methods: ['GET'])]
    public function handle(Request $request): HtmlResponse
    {
        if (!$this->activityCollectionRepository->hasActivityCollectionsWithActivities()) {
            throw new NotFoundHttpException('Not found');
        }

        $view = ActivityCollectionsView::tryFrom((string) $request->query->get('view')) ?? ActivityCollectionsView::TILES;

        return $this->pageRenderer->render(
            cacheability: Cacheability::for(
                cacheKey: sprintf('activity-collections.%s', $view->value),
                cacheTags: CacheTags::of(
                    RootCacheTag::ACTIVITY_COLLECTIONS,
                    RootCacheTag::ACTIVITIES,
                    RootCacheTag::ACTIVITY_IMAGES,
                    RootCacheTag::ACTIVITY_ROUTE,
                ),
                cacheContexts: CacheContexts::of(AuthenticatedCacheContext::class),
            ),
            render: fn (): string => $this->renderFor($view),
            navigationSection: NavigationSection::ACTIVITY_COLLECTIONS,
            metadata: new PageMetadata(
                title: new TranslatableMessage('Activity collections'),
            ),
        );
    }

    private function renderFor(ActivityCollectionsView $view): string
    {
        $activityCollections = $this->activityCollectionRepository->findAll();
        $activityCollectionsWithActivities = ActivityCollectionsWithActivities::create(
            activityCollections: $activityCollections,
            activities: $this->activityRepository->findByIds($activityCollections->getActivityIds()),
        );

        $coverMediaItems = $this->mediaItemRepository->findByIds($activityCollectionsWithActivities->getCoverMediaItemIds())->keyById();

        return $this->twig->load('html/activity/collection/activity-collections.html.twig')->render([
            'activityCollectionsWithActivities' => ActivityCollectionsWithActivities::fromArray($activityCollectionsWithActivities->map(
                static fn (ActivityCollectionWithActivities $activityCollectionWithActivities): ActivityCollectionWithActivities => $activityCollectionWithActivities->withCoverMediaItem(
                    $coverMediaItems[(string) $activityCollectionWithActivities->getCoverMediaItemId()] ?? null,
                ),
            )),
            'leafletMap' => new RealWorldMap(),
            'view' => $view,
        ]);
    }
}
