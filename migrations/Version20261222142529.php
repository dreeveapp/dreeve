<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222142529 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create automation counters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE AutomationCounter (
            counterId VARCHAR(64) NOT NULL,
            name VARCHAR(100) NOT NULL,
            currentValue INTEGER NOT NULL DEFAULT 0,
            userContext VARCHAR(255) NOT NULL,
            PRIMARY KEY(counterId),
            CONSTRAINT UNIQ_AutomationCounter_userContext_name UNIQUE (userContext, name),
            CONSTRAINT CHK_AutomationCounter_currentValue CHECK (currentValue >= 0),
            CONSTRAINT CHK_AutomationCounter_name CHECK (length(name) > 0)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE AutomationCounter');
    }
}
