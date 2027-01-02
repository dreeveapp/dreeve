<?php

declare(strict_types=1);

namespace App\Tests\Domain\Import\Lock;

use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Import\Lock\ImportDataLockIsAlreadyAcquired;
use App\Tests\ContainerTestCase;
use Symfony\Component\Lock\LockFactory;

class ImportDataLockTest extends ContainerTestCase
{
    private ImportDataLock $importDataLock;
    private ImportDataLock $otherImportDataLock;

    public function testAcquireLock(): void
    {
        $this->importDataLock->acquire();
        $this->importDataLock->release();
        $this->importDataLock->acquire();

        $exception = null;
        try {
            $this->importDataLock->acquire();
        } catch (ImportDataLockIsAlreadyAcquired $exception) {
        }
        $this->assertSame('Lock "import_data" is already acquired.', $exception?->getMessage());

        $this->expectExceptionObject(new ImportDataLockIsAlreadyAcquired());

        $this->otherImportDataLock->acquire();
    }

    public function testAcquireLockWhenLockIsExpired(): void
    {
        $this->otherImportDataLock->acquire();
        $this->getConnection()->executeStatement('UPDATE LockKey SET keyExpiration = 1');

        $this->importDataLock->acquire();
        $tokenAfterTakeover = $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey');

        $this->otherImportDataLock->release();
        $this->assertSame($tokenAfterTakeover, $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey'));

        $this->expectExceptionObject(new \RuntimeException('Cannot heartbeat: lock "import_data" is not held by this process'));

        $this->otherImportDataLock->heartbeat();
    }

    public function testHeartBeat(): void
    {
        $this->importDataLock->acquire();
        $this->getConnection()->executeStatement('UPDATE LockKey SET keyExpiration = 1');

        $this->importDataLock->heartbeat();

        $this->assertGreaterThan(
            1,
            $this->getConnection()->fetchOne('SELECT keyExpiration FROM LockKey WHERE keyId = :keyId', ['keyId' => 'import_data']),
        );
    }

    public function testHeartBeatWithUnexistingLock(): void
    {
        $this->expectExceptionObject(new \RuntimeException('Cannot heartbeat: lock "import_data" is not held by this process'));

        $this->importDataLock->heartbeat();
    }

    public function testHeartBeatWhenLockIsHeldByAnotherProcess(): void
    {
        $this->otherImportDataLock->acquire();
        $rowBeforeHeartbeat = $this->getConnection()->fetchAllAssociative('SELECT * FROM LockKey');

        $exception = null;
        try {
            $this->importDataLock->heartbeat();
        } catch (\RuntimeException $exception) {
        }

        $this->assertSame(
            'Cannot heartbeat: lock "import_data" is not held by this process',
            $exception?->getMessage(),
        );
        $this->assertSame($rowBeforeHeartbeat, $this->getConnection()->fetchAllAssociative('SELECT * FROM LockKey'));
    }

    public function testReleaseLockWhenLockIsHeldByAnotherProcess(): void
    {
        $this->importDataLock->acquire();
        $this->importDataLock->release();
        $this->otherImportDataLock->acquire();
        $tokenOfOtherProcess = $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey');

        $this->importDataLock->release();

        $this->assertSame($tokenOfOtherProcess, $this->getConnection()->fetchOne('SELECT keyToken FROM LockKey'));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->importDataLock = new ImportDataLock(
            lockFactory: $this->getContainer()->get(LockFactory::class),
            connection: $this->getConnection(),
        );
        $this->otherImportDataLock = new ImportDataLock(
            lockFactory: $this->getContainer()->get(LockFactory::class),
            connection: $this->getConnection(),
        );
    }
}
