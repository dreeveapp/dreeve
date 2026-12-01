<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201200240 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE LockKey (keyId VARCHAR(64) NOT NULL, keyToken VARCHAR(44) NOT NULL, keyExpiration INTEGER UNSIGNED NOT NULL, PRIMARY KEY (keyId))');
        $this->addSql('DELETE FROM KeyValue WHERE "key" = :key', ['key' => 'lock.importData']);
    }

    public function down(Schema $schema): void
    {
    }
}
