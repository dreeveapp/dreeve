<?php

declare(strict_types=1);

namespace App\Application\Import\FileImport\ImportActivityFiles\Pipeline;

use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Geography\Country\RouteGeographyAnalyzer;
use App\Domain\Integration\Geocoding\Nominatim\CouldNotReverseGeocodeAddress;
use App\Domain\Integration\Geocoding\Nominatim\Nominatim;
use App\Domain\Zwift\ZwiftMap;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(after: ParseActivityFile::class)]
final readonly class AnalyzeRouteGeography implements ImportActivityFileStep
{
    public function __construct(
        private Nominatim $nominatim,
        private RouteGeographyAnalyzer $routeGeographyAnalyzer,
    ) {
    }

    public function process(ActivityImportContext $context): ActivityImportContext
    {
        $activity = $context->getActivity() ?? throw new \RuntimeException('Activity not set on $context');
        $sportType = $activity->getSportType();

        $routeGeography = $activity->getRouteGeography();
        if (!$routeGeography->isReversedGeocoded() && $activity->getStartingCoordinate() instanceof Coordinate) {
            if ($activity->isZwiftRide()) {
                if (($zwiftMap = $activity->getLeafletMap()) instanceof ZwiftMap) {
                    $routeGeography = $routeGeography->updateWith([
                        'state' => $zwiftMap->getId(),
                    ]);
                }
            } elseif ($sportType->supportsReverseGeocoding()) {
                try {
                    $routeGeography = $routeGeography->updateWith(
                        $this->nominatim->reverseGeocode($activity->getStartingCoordinate())
                    );
                } catch (CouldNotReverseGeocodeAddress) {
                }
            }
        }

        if (!$activity->getRouteGeography()->hasBeenAnalyzedForRouteGeography()
            && !$activity->isZwiftRide()
            && $sportType->supportsReverseGeocoding() && $activity->getEncodedPolyline() instanceof EncodedPolyline) {
            $routeGeography = $routeGeography->updateWith([
                RouteGeography::PASSED_TROUGH_COUNTRIES => $this->routeGeographyAnalyzer->analyzeForPolyline(
                    $activity->getEncodedPolyline()
                ),
            ]);
        }

        return $context->withActivity($activity->withRouteGeography($routeGeography));
    }
}
