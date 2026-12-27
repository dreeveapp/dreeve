<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227170847 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxHeartRate INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN averagePower INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxPower INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN averageCadence INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityLap ADD COLUMN maxCadence INTEGER DEFAULT NULL');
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
