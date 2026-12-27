<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Domain\Activity\Stream\Metric\ActivityStreamMetricType;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Import\RefreshFromFiles\RefreshableActivityField;
use App\Infrastructure\Doctrine\Migrations\ActivityFieldRefresh\ActivityFieldRefreshMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261226214649 extends ActivityFieldRefreshMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'DELETE FROM ActivityStreamMetric
             WHERE metricType = :metricType
             AND streamType = :streamType
             AND activityId IN (SELECT activityId FROM ActivityStream WHERE streamType = :streamType)',
            [
                'metricType' => ActivityStreamMetricType::VALUE_DISTRIBUTION->value,
                'streamType' => StreamType::HEART_RATE->value,
            ]
        );

        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxHeartRate INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN averagePower INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxPower INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN averageCadence INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxCadence INTEGER DEFAULT NULL');
    }

    public function postUp(Schema $schema): void
    {
        $this->activityFieldsToRefresh->add(RefreshableActivityField::AVERAGE_HEART_RATE);
        $this->activityFieldsToRefresh->add(RefreshableActivityField::LAPS);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ActivityLap DROP COLUMN maxHeartRate');
        $this->addSql('ALTER TABLE ActivityLap DROP COLUMN averagePower');
        $this->addSql('ALTER TABLE ActivityLap DROP COLUMN maxPower');
        $this->addSql('ALTER TABLE ActivityLap DROP COLUMN averageCadence');
        $this->addSql('ALTER TABLE ActivityLap DROP COLUMN maxCadence');
    }
}
