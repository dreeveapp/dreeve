<?php

declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Application\AppUrl;
use App\Domain\Activity\Activity;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Media\ImageOrientation;
use App\Domain\Segment\Segment;
use App\Infrastructure\Http\Request\RedirectTo;
use App\Infrastructure\ValueObject\String\FilteredUrl;
use App\Infrastructure\ValueObject\String\RelativeUrl;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final readonly class UrlTwigExtension
{
    public function __construct(
        private AppUrl $appUrl,
        private RequestStack $requestStack,
        private UrlGeneratorInterface $urlGenerator,
        private StringTwigExtension $stringTwigExtension,
        private SvgsTwigExtension $svgsTwigExtension,
    ) {
    }

    #[AsTwigFunction('relativeUrl')]
    public function toRelativeUrl(string $path): string
    {
        return RelativeUrl::from($path, $this->appUrl)->toRelativeUrl();
    }

    #[AsTwigFunction('absoluteUrl')]
    public function toAbsoluteUrl(string $path): string
    {
        return (string) $this->appUrl->withPath($path);
    }

    #[AsTwigFunction('relativeUrlWithRedirectTo')]
    public function toRelativeUrlWithRedirectTo(string $path, string $redirectTo): string
    {
        $url = RelativeUrl::from($path, $this->appUrl)->toRelativeUrl();

        return $url
            .(str_contains($url, '?') ? '&' : '?')
            .RedirectTo::QUERY_PARAM
            .'='.rawurlencode(RelativeUrl::from($redirectTo, $this->appUrl)->toRelativeUrl());
    }

    #[AsTwigFunction('redirectUrl')]
    public function toRedirectUrl(string $default): string
    {
        if (!($request = $this->requestStack->getCurrentRequest()) instanceof Request) {
            return $default;
        }
        $redirectTo = RedirectTo::fromRequest($request, $this->appUrl);

        return $redirectTo instanceof RedirectTo ? (string) $redirectTo : $default;
    }

    /**
     * @param array<string, mixed> $filters
     */
    #[AsTwigFunction('filteredUrl')]
    public function toFilteredUrl(string $path, array $filters): string
    {
        return FilteredUrl::from($path, $filters, $this->appUrl)->toRelativeUrl();
    }

    #[AsTwigFunction('placeholderImage')]
    public function placeholderImage(?ImageOrientation $imageOrientation = null): string
    {
        if (ImageOrientation::PORTRAIT === $imageOrientation) {
            return $this->toRelativeUrl('/assets/placeholder-portrait.webp');
        }

        return $this->toRelativeUrl('/assets/placeholder.webp');
    }

    #[AsTwigFilter('countryIcon')]
    public function countryIcon(string $countryCode): string
    {
        return $this->toRelativeUrl('/assets/images/flags/'.strtolower($countryCode).'.svg');
    }

    #[AsTwigFilter('activityIcon', isSafe: ['html'])]
    public function renderActivityIcon(Activity $activity): string
    {
        return match (true) {
            !$activity->getSportType()->isVirtualRide() => $this->svgsTwigExtension->svgSportType($activity->getSportType()),
            $activity->isZwiftRide() => $this->svgsTwigExtension->svg('zwift-logo'),
            $activity->isRouvyRide() => $this->svgsTwigExtension->svg('rouvy-logo'),
            $activity->isMyWhooshRide() => $this->svgsTwigExtension->svg('my-whoosh-logo'),
            default => $this->svgsTwigExtension->svgSportType(SportType::RIDE),
        };
    }

    #[AsTwigFilter('activityLink', isSafe: ['html'])]
    public function renderActivityTitleLink(Activity $activity, ?int $ellipses = null, bool $truncate = false): string
    {
        $activityTitle = $activity->getName();

        return sprintf(
            '<a href="%s" class="flex items-center gap-x-1 font-medium text-blue-600 hover:underline">%s<span class="%s">%s</span></a>',
            $this->toRelativeUrl($this->urlGenerator->generate('activity', ['activityId' => (string) $activity->getId()])),
            $this->renderActivityIcon($activity),
            $truncate ? 'truncate' : '',
            htmlspecialchars($ellipses ? $this->stringTwigExtension->doEllipses($activityTitle, $ellipses) : $activityTitle)
        );
    }

    #[AsTwigFilter('segmentLink', isSafe: ['html'])]
    public function renderSegmentTitleLink(Segment $segment): string
    {
        $segmentIcon = match (true) {
            !$segment->getSportType()->isVirtualRide() => $this->svgsTwigExtension->svgSportType($segment->getSportType()),
            $segment->isZwiftSegment() => $this->svgsTwigExtension->svg('zwift-logo'),
            $segment->isRouvySegment() => $this->svgsTwigExtension->svg('rouvy-logo'),
            $segment->isMyWhooshSegment() => $this->svgsTwigExtension->svg('my-whoosh-logo'),
            default => $this->svgsTwigExtension->svgSportType(SportType::RIDE),
        };

        $segmentTitle = $segment->getName();

        return sprintf(
            '<a href="%s" class="flex items-center gap-x-1 font-medium text-blue-600 hover:underline">%s<span class="truncate">%s</span></a>',
            $this->toRelativeUrl($this->urlGenerator->generate('segment', ['segmentId' => (string) $segment->getId()])),
            $segmentIcon,
            htmlspecialchars($this->stringTwigExtension->doEllipses((string) $segmentTitle, 50))
        );
    }
}
