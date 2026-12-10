<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\PageMetadata\PageMetadata;
use App\Application\PageRenderer;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\Context\AuthenticatedCacheContext;
use App\Infrastructure\Cache\Context\CacheContexts;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Tests\ContainerTestCase;
use App\Tests\ProvideTestData;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class PageRendererTest extends ContainerTestCase
{
    use ProvideTestData;

    public function testItLetsTheBrowserStoreAPageWithoutCacheContexts(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(RequestStack::class)->push(new Request(attributes: ['_route' => 'dashboard']));

        $response = $this->getContainer()->get(PageRenderer::class)->render(
            cacheability: Cacheability::for('page', CacheTags::of(RootCacheTag::ACTIVITIES)),
            render: fn (): string => '',
            navigationSection: null,
            metadata: new PageMetadata(title: 'Page', description: 'The page'),
        );

        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testItNeverLetsTheBrowserStoreAPageWithCacheContexts(): void
    {
        $this->provideFullTestSet();
        $this->getContainer()->get(RequestStack::class)->push(new Request(attributes: ['_route' => 'dashboard']));

        $response = $this->getContainer()->get(PageRenderer::class)->render(
            cacheability: Cacheability::for(
                cacheKey: 'page',
                cacheTags: CacheTags::of(RootCacheTag::ACTIVITIES),
                cacheContexts: CacheContexts::of(AuthenticatedCacheContext::class),
            ),
            render: fn (): string => '',
            navigationSection: null,
            metadata: new PageMetadata(title: 'Page', description: 'The page'),
        );

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
