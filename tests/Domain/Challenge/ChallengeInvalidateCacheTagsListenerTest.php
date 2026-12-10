<?php

declare(strict_types=1);

namespace App\Tests\Domain\Challenge;

use App\Domain\Challenge\Challenge;
use App\Domain\Challenge\ChallengeId;
use App\Domain\Challenge\ChallengeRepository;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\Render\RenderCache;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;

class ChallengeInvalidateCacheTagsListenerTest extends ContainerTestCase
{
    private ChallengeRepository $challengeRepository;
    private RenderCache $renderCache;

    public function testItInvalidatesWhenAChallengeIsImported(): void
    {
        $this->warmUpChallengesRenderCache();

        $this->challengeRepository->add(Challenge::create(
            challengeId: ChallengeId::fromUnprefixed('imported'),
            createdOn: SerializableDateTime::fromString('2023-10-10'),
            name: 'Challenge',
            logoUrl: null,
            slug: 'challenge',
        ));

        $this->assertFalse($this->renderCache->get(
            cacheKey: 'challenges',
            cacheability: Cacheability::for('stub', CacheTags::of(RootCacheTag::CHALLENGES)),
            callback: fn (): string => 'rendered',
        )->wasServedFromCache());
    }

    public function testItDoesNotInvalidateWhenAChallengeIsMerelyHydratedAndStored(): void
    {
        $this->warmUpChallengesRenderCache();

        $this->challengeRepository->add(ChallengeBuilder::fromDefaults()->build());

        $this->assertTrue($this->renderCache->get(
            cacheKey: 'challenges',
            cacheability: Cacheability::for('stub', CacheTags::of(RootCacheTag::CHALLENGES)),
            callback: fn (): string => 'rendered',
        )->wasServedFromCache());
    }

    private function warmUpChallengesRenderCache(): void
    {
        $this->renderCache->get(
            cacheKey: 'challenges',
            cacheability: Cacheability::for('stub', CacheTags::of(RootCacheTag::CHALLENGES)),
            callback: fn (): string => 'rendered',
        );
        $this->assertTrue($this->renderCache->get(
            cacheKey: 'challenges',
            cacheability: Cacheability::for('stub', CacheTags::of(RootCacheTag::CHALLENGES)),
            callback: fn (): string => 'rendered',
        )->wasServedFromCache());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->challengeRepository = $this->getContainer()->get(ChallengeRepository::class);
        $this->renderCache = $this->getContainer()->get(RenderCache::class);
        $this->renderCache->clear();
    }
}
