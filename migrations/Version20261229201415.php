<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229201415 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "DELETE FROM SegmentEffort
             WHERE segmentEffortId IN (
                 SELECT SegmentEffort.segmentEffortId
                 FROM SegmentEffort
                 INNER JOIN Segment ON Segment.segmentId = SegmentEffort.segmentId
                 INNER JOIN Activity ON Activity.activityId = SegmentEffort.activityId
                 WHERE Segment.type = 'custom'
                 AND Activity.sportType != Segment.sportType
                 AND NOT (
                     Segment.sportType IN ('Ride', 'MountainBikeRide', 'GravelRide', 'EBikeRide', 'EMountainBikeRide', 'VirtualRide', 'Velomobile')
                     AND Activity.sportType IN ('Ride', 'MountainBikeRide', 'GravelRide', 'EBikeRide', 'EMountainBikeRide', 'VirtualRide', 'Velomobile')
                 )
                 AND NOT (
                     Segment.sportType IN ('Run', 'TrailRun', 'VirtualRun')
                     AND Activity.sportType IN ('Run', 'TrailRun', 'VirtualRun')
                 )
                 AND NOT (
                     Segment.sportType IN ('Walk', 'Hike')
                     AND Activity.sportType IN ('Walk', 'Hike')
                 )
             )"
        );
    }

    public function down(Schema $schema): void
    {
    }
}
