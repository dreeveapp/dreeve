<?php

namespace App\Tests\Infrastructure\Mutex;

use App\Infrastructure\Mutex\LockIsAlreadyAcquired;
use App\Infrastructure\Mutex\LockName;
use App\Infrastructure\Mutex\Mutex;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Time\Clock\PausedClock;

class MutexTest extends ContainerTestCase
{
    private Mutex $mutex;

    public function testAcquireLockWhenNewLock(): void
    {
        $this->mutex->acquireLock('myProcess');
        $this->mutex->releaseLock();
        $this->mutex->acquireLock('myProcess');

        $this->expectExceptionObject(new LockIsAlreadyAcquired(
            name: LockName::IMPORT_DATA->value,
            lockAcquiredBy: 'myProcess',
        ));

        $this->mutex->acquireLock('otherProcess');
    }

    public function testAcquireLockWhenLockIsStale(): void
    {
        $this->getConnection()->executeStatement('INSERT INTO KeyValue (key, value) VALUES (:key, :value)', [
            'key' => 'lock.importData',
            'value' => Json::encode([
                'heartbeat' => 1,
                'lockAcquiredBy' => 'otherProcess',
                'ownerToken' => 'otherToken',
            ]),
        ]);

        $this->mutex->acquireLock('myProcess');
        $this->mutex->heartbeat();

        $value = Json::decode($this->getConnection()->fetchOne('SELECT `value` FROM KeyValue WHERE `key` = :key', [
            'key' => 'lock.importData',
        ]));
        $this->assertSame('myProcess', $value['lockAcquiredBy']);
    }

    public function testHeartBeat(): void
    {
        $this->mutex->acquireLock('myProcess');
        $valueBeforeHeartbeat = Json::decode($this->getConnection()->fetchOne('SELECT `value` FROM KeyValue WHERE `key` = :key', [
            'key' => 'lock.importData',
        ]));

        $clock = PausedClock::fromString('2025-11-01 10:15:00');
        $otherMutex = new Mutex(
            connection: $this->getConnection(),
            clock: $clock,
            lockName: LockName::IMPORT_DATA,
        );
        $otherMutex->heartbeat();

        $this->assertSame(
            [...$valueBeforeHeartbeat, 'heartbeat' => $clock->now()->getTimestamp()],
            Json::decode($this->getConnection()->fetchOne('SELECT `value` FROM KeyValue WHERE `key` = :key', [
                'key' => 'lock.importData',
            ])),
        );

        $this->expectExceptionObject(new LockIsAlreadyAcquired(
            name: LockName::IMPORT_DATA->value,
            lockAcquiredBy: 'myProcess',
        ));

        $this->mutex->acquireLock('myProcess');
    }

    public function testHeartBeatWithUnexistingLock(): void
    {
        $this->expectExceptionObject(new \RuntimeException('Cannot heartbeat: lock "importData" is not held by this process'));

        $this->mutex->heartbeat();
    }

    public function testHeartBeatWhenLockIsHeldByAnotherProcess(): void
    {
        $this->mutex->acquireLock('myProcess');

        $value = Json::encode([
            'heartbeat' => 1,
            'lockAcquiredBy' => 'otherProcess',
            'ownerToken' => 'otherToken',
        ]);
        $this->getConnection()->executeStatement('UPDATE KeyValue SET value = :value WHERE `key` = :key', [
            'key' => 'lock.importData',
            'value' => $value,
        ]);

        $exception = null;
        try {
            $this->mutex->heartbeat();
        } catch (\RuntimeException $exception) {
        }

        $this->assertSame(
            'Cannot heartbeat: lock "importData" is not held by this process',
            $exception?->getMessage(),
        );
        $this->assertSame(
            $value,
            $this->getConnection()->fetchOne('SELECT `value` FROM KeyValue WHERE `key` = :key', [
                'key' => 'lock.importData',
            ]),
        );
    }

    public function testReleaseLockWhenLockIsHeldByAnotherProcess(): void
    {
        $this->mutex->acquireLock('myProcess');
        $this->mutex->releaseLock();

        $value = Json::encode([
            'heartbeat' => 1,
            'lockAcquiredBy' => 'otherProcess',
            'ownerToken' => 'otherToken',
        ]);
        $this->getConnection()->executeStatement('INSERT INTO KeyValue (key, value) VALUES (:key, :value)', [
            'key' => 'lock.importData',
            'value' => $value,
        ]);

        $this->mutex->releaseLock();

        $this->assertSame(
            $value,
            $this->getConnection()->fetchOne('SELECT `value` FROM KeyValue WHERE `key` = :key', [
                'key' => 'lock.importData',
            ]),
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->mutex = new Mutex(
            connection: $this->getConnection(),
            clock: PausedClock::fromString('2025-11-01 10:00:00'),
            lockName: LockName::IMPORT_DATA,
        );
    }
}
