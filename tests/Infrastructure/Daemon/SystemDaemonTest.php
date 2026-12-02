<?php

namespace App\Tests\Infrastructure\Daemon;

use App\Domain\Import\ImportMode;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Config\ManagedMode;
use App\Infrastructure\Daemon\SystemDaemon;
use App\Infrastructure\Mutex\Mutex;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Time\Clock\PausedClock;

class SystemDaemonTest extends ContainerTestCase
{
    private SystemDaemon $systemDaemon;

    public function testClearStaleCronLocksRemovesLeftoverLocks(): void
    {
        $this->getConnection()->executeStatement('INSERT INTO KeyValue (key, value) VALUES (:key, :value)', [
            'key' => 'lock.importData',
            'value' => Json::encode([
                'heartbeat' => 1,
                'lockAcquiredBy' => 'killed-cron-process',
            ]),
        ]);

        $this->systemDaemon->clearStaleCronLocks();

        $this->assertFalse(
            $this->getConnection()->fetchOne(
                'SELECT `value` FROM KeyValue WHERE `key` = :key',
                ['key' => 'lock.importData']
            ),
            'Stale lock "lock.importData" should have been cleared on daemon startup'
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
            mutex: $this->getContainer()->get(Mutex::class),
        );
    }
}
