<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Domain\Activity\Stream\Metric\ActivityStreamMetricType;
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
            'DELETE FROM ActivityStreamMetric WHERE metricType = :metricType',
            ['metricType' => ActivityStreamMetricType::VALUE_DISTRIBUTION->value]
        );
    }

    public function postUp(Schema $schema): void
    {
        $this->activityFieldsToRefresh->add(RefreshableActivityField::AVERAGE_HEART_RATE);
    }

    public function down(Schema $schema): void
    {
    }
}
