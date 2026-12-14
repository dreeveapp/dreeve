<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214194734 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM ActivityBestEffort WHERE activityId IN (SELECT activityId FROM ActivityBestEffort WHERE distanceInMeter IN (21097, 42194))');
    }

    public function down(Schema $schema): void
    {
    }
}
