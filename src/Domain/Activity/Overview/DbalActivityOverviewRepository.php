<?php

declare(strict_types=1);

namespace App\Domain\Activity\Overview;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Gear\GearId;
use App\Domain\Gear\RecordingDevice\RecordingDeviceId;
use App\Infrastructure\Repository\DbalRepository;
use App\Infrastructure\Repository\Overview;
use App\Infrastructure\Repository\Pagination;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\ArrayParameterType;

final readonly class DbalActivityOverviewRepository extends DbalRepository implements ActivityOverviewRepository
{
    private const string HAS_IMAGES_EXPRESSION = 'COALESCE(JSON_ARRAY_LENGTH(a.mediaItemIds), 0) > 0';
    private const string HAS_MISSING_DATA_EXPRESSION = 'a.startingCoordinateLatitude IS NOT NULL AND (
        (a.sportType IN (:reverseGeocodingSportTypes) AND JSON_EXTRACT(a.routeGeography, "$.is_reverse_geocoded") IS NULL)
        OR (a.sportType IN (:weatherSportTypes) AND a.weather IS NULL)
    )';

    public function find(Pagination $pagination, ActivityOverviewFilters $filters): Overview
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->select(
                'a.activityId',
                'a.name',
                'a.sportType',
                'a.startDateTime',
                'a.importSource',
                'a.deviceName',
                'a.isCommute',
                'JSON_ARRAY_LENGTH(a.mediaItemIds) AS totalImageCount',
                'a.startingCoordinateLatitude',
                'a.weather IS NULL AS weatherIsMissing',
                'JSON_EXTRACT(a.routeGeography, "$.is_reverse_geocoded") AS isReverseGeocoded',
                'g.name AS gearName',
            )
            ->from('Activity', 'a')
            ->leftJoin('a', 'Gear', 'g', 'a.gearId = g.gearId')
            ->orderBy('a.startDateTime', 'DESC')
            ->setFirstResult($pagination->getOffset())
            ->setMaxResults($pagination->getLimit());

        $countQueryBuilder = $this->connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('Activity', 'a');

        foreach ([$queryBuilder, $countQueryBuilder] as $builder) {
            if (($sportType = $filters->getSportType()) instanceof SportType) {
                $builder
                    ->andWhere('a.sportType = :sportType')
                    ->setParameter('sportType', $sportType->value);
            }
            $gearId = $filters->getGearId();
            if ((string) GearId::none() === (string) $gearId) {
                $builder->andWhere('a.gearId IS NULL');
            } elseif ($gearId instanceof GearId) {
                $builder
                    ->andWhere('a.gearId = :gearId')
                    ->setParameter('gearId', (string) $gearId);
            }
            $device = $filters->getDevice();
            if ((string) RecordingDeviceId::none() === $device) {
                $builder->andWhere('a.deviceName IS NULL');
            } elseif (null !== $device) {
                $builder
                    ->andWhere('a.deviceName = :deviceName')
                    ->setParameter('deviceName', $device);
            }
            if (($importSource = $filters->getImportSource()) instanceof ImportSource) {
                $builder
                    ->andWhere('a.importSource = :importSource')
                    ->setParameter('importSource', $importSource->value);
            }
            if (($excludedFrom = $filters->getExcludedFrom()) instanceof ActivityExclusion) {
                $builder
                    ->andWhere('EXISTS (SELECT 1 FROM json_each(a.excludedFrom) WHERE json_each.value = :excludedFrom)')
                    ->setParameter('excludedFrom', $excludedFrom->value);
            }
            if (null !== $hasImages = $filters->hasImages()) {
                $builder->andWhere($hasImages ? self::HAS_IMAGES_EXPRESSION : 'NOT ('.self::HAS_IMAGES_EXPRESSION.')');
            }
            if (null !== $hasMissingData = $filters->hasMissingData()) {
                $builder
                    ->andWhere($hasMissingData ? self::HAS_MISSING_DATA_EXPRESSION : 'NOT ('.self::HAS_MISSING_DATA_EXPRESSION.')')
                    ->setParameter('reverseGeocodingSportTypes', SportTypes::thatSupportReverseGeocoding()->toValues(), ArrayParameterType::STRING)
                    ->setParameter('weatherSportTypes', SportTypes::thatSupportWeather()->toValues(), ArrayParameterType::STRING);
            }
        }

        $results = $queryBuilder
            ->executeQuery()
            ->fetchAllAssociative();

        $total = (int) $countQueryBuilder
            ->executeQuery()
            ->fetchOne();

        return Overview::create(
            pagination: $pagination,
            total: $total,
            items: array_map($this->hydrate(...), $results),
        );
    }

    public function search(string $query, int $limit): array
    {
        $tokens = array_filter(preg_split('/\s+/', trim($query)) ?: []);
        if ([] === $tokens) {
            return [];
        }

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select(
                'a.activityId',
                'a.name',
                'a.sportType',
                'a.startDateTime',
                'a.importSource',
                'a.deviceName',
                'a.isCommute',
                'JSON_ARRAY_LENGTH(a.mediaItemIds) AS totalImageCount',
                'a.startingCoordinateLatitude',
                'a.weather IS NULL AS weatherIsMissing',
                'JSON_EXTRACT(a.routeGeography, "$.is_reverse_geocoded") AS isReverseGeocoded',
                'g.name AS gearName',
            )
            ->from('Activity', 'a')
            ->leftJoin('a', 'Gear', 'g', 'a.gearId = g.gearId')
            ->orderBy('a.startDateTime', 'DESC')
            ->setMaxResults($limit);

        foreach (array_values($tokens) as $index => $token) {
            $parameter = 'token'.$index;
            $queryBuilder->andWhere(sprintf(
                '(a.name LIKE :%1$s OR a.activityId LIKE :%1$s OR a.startDateTime LIKE :%1$s OR a.sportType LIKE :%1$s)',
                $parameter
            ));
            $queryBuilder->setParameter($parameter, '%'.$token.'%');
        }

        return array_map(
            $this->hydrate(...),
            $queryBuilder->executeQuery()->fetchAllAssociative()
        );
    }

    /**
     * @param array<string, mixed> $result
     */
    private function hydrate(array $result): ActivityOverviewItem
    {
        $startDate = SerializableDateTime::fromString($result['startDateTime']);
        $sportType = SportType::from($result['sportType']);

        return ActivityOverviewItem::fromState(
            activityId: ActivityId::fromString($result['activityId']),
            name: '' !== trim((string) $result['name'])
                ? ActivityName::fromString($result['name'])
                : ActivityName::from($startDate, $sportType),
            sportType: $sportType,
            startDate: $startDate,
            importSource: ImportSource::from($result['importSource']),
            gearName: $result['gearName'] ?? null,
            deviceName: $result['deviceName'] ?? null,
            isCommute: (bool) ($result['isCommute'] ?? false),
            totalImageCount: (int) ($result['totalImageCount'] ?? 0),
            canBeEnriched: !is_null($result['startingCoordinateLatitude'])
                && (($sportType->supportsReverseGeocoding() && is_null($result['isReverseGeocoded']))
                    || ($sportType->supportsWeather() && (bool) $result['weatherIsMissing'])),
        );
    }
}
