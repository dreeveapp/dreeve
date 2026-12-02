<?php

namespace App\Tests\Infrastructure\Mutex;

use App\Infrastructure\Mutex\LockIsAlreadyAcquired;
use App\Infrastructure\Mutex\Mutex;
use App\Tests\ContainerTestCase;
use Symfony\Component\Lock\LockFactory;

class MutexTest extends ContainerTestCase
{
    private Mutex $mutex;
    private Mutex $otherMutex;

    public function testAcquireLock(): void
    {
        $this->mutex->acquireLock();
        $this->mutex->releaseLock();
        $this->mutex->acquireLock();

        $exception = null;
        try {
            $this->mutex->acquireLock();
        } catch (LockIsAlreadyAcquired $exception) {
        }
        $this->assertSame('Lock "importData" is already acquired.', $exception?->getMessage());

        $this->expectExceptionObject(new LockIsAlreadyAcquired('importData'));

        $this->otherMutex->acquireLock();
    }

    public function testAcquireLockWhenLockIsExpired(): void
    {
        $this->otherMutex->acquireLock();
        $this->getConnection()->executeStatement('UPDATE LockKey SET keyExpiration = 1');

        $this->mutex->acquireLock();
        $tokenAfterTakeover = $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey');

        $this->otherMutex->releaseLock();
        $this->assertSame($tokenAfterTakeover, $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey'));

        $this->expectExceptionObject(new \RuntimeException('Cannot heartbeat: lock "importData" is not held by this process'));

        $this->otherMutex->heartbeat();
    }

    public function testHeartBeat(): void
    {
        $this->mutex->acquireLock();
        $this->getConnection()->executeStatement('UPDATE LockKey SET keyExpiration = 1');

        $this->mutex->heartbeat();

        $this->assertGreaterThan(
            1,
            $this->getConnection()->fetchOne('SELECT keyExpiration FROM LockKey WHERE keyId = :keyId', ['keyId' => 'importData']),
        );
    }

    public function testHeartBeatWithUnexistingLock(): void
    {
        $this->expectExceptionObject(new \RuntimeException('Cannot heartbeat: lock "importData" is not held by this process'));

        $this->mutex->heartbeat();
    }

    public function testHeartBeatWhenLockIsHeldByAnotherProcess(): void
    {
        $this->otherMutex->acquireLock();
        $rowBeforeHeartbeat = $this->getConnection()->fetchAllAssociative('SELECT * FROM LockKey');

        $exception = null;
        try {
            $this->mutex->heartbeat();
        } catch (\RuntimeException $exception) {
        }

        $this->assertSame(
            'Cannot heartbeat: lock "importData" is not held by this process',
            $exception?->getMessage(),
        );
        $this->assertSame($rowBeforeHeartbeat, $this->getConnection()->fetchAllAssociative('SELECT * FROM LockKey'));
    }

    public function testReleaseLockWhenLockIsHeldByAnotherProcess(): void
    {
        $this->mutex->acquireLock();
        $this->mutex->releaseLock();
        $this->otherMutex->acquireLock();
        $tokenOfOtherProcess = $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey');

        $this->mutex->releaseLock();

        $this->assertSame($tokenOfOtherProcess, $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey'));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->mutex = new Mutex(
            lockFactory: $this->getContainer()->get(LockFactory::class),
            connection: $this->getConnection(),
        );
        $this->otherMutex = new Mutex(
            lockFactory: $this->getContainer()->get(LockFactory::class),
            connection: $this->getConnection(),
        );
    }
}
