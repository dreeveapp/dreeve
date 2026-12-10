<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Daemon;

use App\Domain\Import\ImportMode;
use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Config\ManagedMode;
use App\Infrastructure\Daemon\SystemDaemon;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Time\Clock\PausedClock;

class SystemDaemonTest extends ContainerTestCase
{
    private SystemDaemon $systemDaemon;

    public function testClearStaleCronLocksRemovesLeftoverLocks(): void
    {
        $this->getConnection()->executeStatement(
            'INSERT INTO LockKey (keyId, keyToken, keyExpiration) VALUES (:keyId, :keyToken, :keyExpiration)',
            ['keyId' => 'importData', 'keyToken' => 'killed-cron-process', 'keyExpiration' => 4102444800]
        );

        $this->systemDaemon->clearStaleCronLocks();

        $this->assertFalse(
            $this->getConnection()->fetchOne(
                'SELECT keyToken FROM LockKey WHERE keyId = :keyId',
                ['keyId' => 'importData']
            ),
            'Stale lock "importData" should have been cleared on daemon startup'
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->systemDaemon = new SystemDaemon(
            clock: PausedClock::fromString('2025-11-01 10:00:00'),
            settingsRepository: $this->getContainer()->get(SettingsRepository::class),
            importMode: ImportMode::FILES,
            managedMode: ManagedMode::fromString('0'),
            importDataLock: $this->getContainer()->get(ImportDataLock::class),
        );
    }
}
