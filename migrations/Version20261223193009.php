<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223193009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ActivityCollection ADD COLUMN raceDistance DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE ActivityCollection ADD COLUMN raceDistanceUnit VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ActivityCollection DROP COLUMN raceDistance');
        $this->addSql('ALTER TABLE ActivityCollection DROP COLUMN raceDistanceUnit');
    }
}
