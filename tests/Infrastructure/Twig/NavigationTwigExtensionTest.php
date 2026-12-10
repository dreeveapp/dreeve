<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Twig;

use App\Domain\Activity\ActivityIdRepository;
use App\Domain\Import\ImportMode;
use App\Domain\Segment\SegmentRepository;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Twig\NavigationTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class NavigationTwigExtensionTest extends TestCase
{
    /**
     * @param array<string, bool> $rules
     */
    #[DataProvider('provideRules')]
    public function testItShouldDetermineWhetherNavItemIsActive(
        string $currentPath,
        array $rules,
        bool $expected,
    ): void {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create($currentPath));

        self::assertSame(
            $expected,
            new NavigationTwigExtension(
                $requestStack,
                $this->createStub(SettingsRepository::class),
                ImportMode::FILES,
                $this->createStub(ActivityIdRepository::class),
                $this->createStub(SegmentRepository::class),
            )->isActiveNavItem($rules)
        );
    }

    /**
     * @return iterable<string, array{string, array<string, bool>, bool}>
     */
    public static function provideRules(): iterable
    {
        yield 'exact match' => ['/admin', ['/admin' => true], true];
        yield 'exact rule does not match a sub-path' => ['/admin/upload', ['/admin' => true], false];
        yield 'exact rule does not match a different path' => ['/admin/gear', ['/admin' => true], false];

        yield 'sub-path rule matches the page itself' => ['/admin/dashboard', ['/admin/dashboard' => false], true];
        yield 'sub-path rule matches a child page' => ['/admin/dashboard/config', ['/admin/dashboard' => false], true];
        yield 'sub-path rule matches a deeper descendant' => ['/admin/dashboard/config/edit', ['/admin/dashboard' => false], true];
        yield 'sub-path rule does not match a sibling sharing a prefix' => ['/admin/dashboard-config', ['/admin/dashboard' => false], false];
        yield 'sub-path rule does not match an unrelated path' => ['/admin/gear', ['/admin/dashboard' => false], false];

        yield 'trailing slash in rule is normalised' => ['/admin/upload/history', ['/admin/upload/' => false], true];

        yield 'active when any of multiple rules matches the exact one' => ['/admin', ['/admin' => true, '/admin/upload' => false], true];
        yield 'active when any of multiple rules matches the sub-path one' => ['/admin/upload/history', ['/admin' => true, '/admin/upload' => false], true];
        yield 'inactive when no rule matches' => ['/admin/gear', ['/admin' => true, '/admin/upload' => false], false];

        yield 'empty rules are never active' => ['/admin', [], false];
    }

    public function testItIsNeverActiveWithoutACurrentRequest(): void
    {
        $extension = new NavigationTwigExtension(
            requestStack: new RequestStack(),
            settingsRepository: $this->createStub(SettingsRepository::class),
            importMode: ImportMode::FILES,
            activityIdRepository: $this->createStub(ActivityIdRepository::class),
            segmentRepository: $this->createStub(SegmentRepository::class),
        );

        self::assertFalse($extension->isActiveNavItem(['/admin' => true]));
    }

    #[DataProvider('provideSegmentManagementAvailability')]
    public function testItShouldDetermineWhetherSegmentManagementIsAvailable(
        ImportMode $importMode,
        int $numberOfActivities,
        int $numberOfSegments,
        bool $expected,
    ): void {
        $activityIdRepository = $this->createStub(ActivityIdRepository::class);
        $activityIdRepository->method('count')->willReturn($numberOfActivities);
        $segmentRepository = $this->createStub(SegmentRepository::class);
        $segmentRepository->method('count')->willReturn($numberOfSegments);

        self::assertSame(
            $expected,
            new NavigationTwigExtension(
                requestStack: new RequestStack(),
                settingsRepository: $this->createStub(SettingsRepository::class),
                importMode: $importMode,
                activityIdRepository: $activityIdRepository,
                segmentRepository: $segmentRepository,
            )->isSegmentManagementAvailable()
        );
    }

    /**
     * @return iterable<string, array{ImportMode, int, int, bool}>
     */
    public static function provideSegmentManagementAvailability(): iterable
    {
        yield 'never in Strava API mode' => [ImportMode::STRAVA_API, 1, 1, false];
        yield 'not without activities and segments' => [ImportMode::FILES, 0, 0, false];
        yield 'with activities only' => [ImportMode::FILES, 1, 0, true];
        yield 'with segments only' => [ImportMode::FILES, 0, 1, true];
        yield 'with activities and segments' => [ImportMode::FILES, 1, 1, true];
    }
}
