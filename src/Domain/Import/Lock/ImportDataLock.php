<?php

declare(strict_types=1);

namespace App\Domain\Import\Lock;

use Doctrine\DBAL\Connection;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key as SymfonyLockKey;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Time\Duration;

final class ImportDataLock
{
    private const string LOCK_NAME = 'importData';

    private readonly SymfonyLockKey $key;
    private readonly SharedLockInterface $lock;
    private bool $shutdownRegistered = false;

    public function __construct(
        LockFactory $lockFactory,
        private readonly Connection $connection,
    ) {
        $this->key = new SymfonyLockKey(self::LOCK_NAME);
        $this->lock = $lockFactory->createLockFromKey(
            key: $this->key,
            ttl: Duration::fromMinutes(20)->seconds,
            autoRelease: false,
        );
    }

    public function acquire(): void
    {
        if ($this->lock->isAcquired() || !$this->lock->acquire()) {
            throw new ImportDataLockIsAlreadyAcquired(self::LOCK_NAME);
        }

        $this->registerShutdownOnce();
    }

    public function heartbeat(): void
    {
        try {
            $this->lock->refresh();
        } catch (LockConflictedException $e) {
            throw new \RuntimeException(sprintf('Cannot heartbeat: lock "%s" is not held by this process', self::LOCK_NAME), previous: $e);
        }
    }

    public function release(): void
    {
        $this->lock->release();
    }

    public function forceRelease(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM LockKey WHERE keyId = :key',
            ['key' => self::LOCK_NAME]
        );
    }

    private function registerShutdownOnce(): void
    {
        if ($this->shutdownRegistered) {
            return;
        }

        $this->shutdownRegistered = true;
        if ('test' === $_ENV['APP_ENV']) {
            return;
        }
        register_shutdown_function(fn () => $this->release()); // @codeCoverageIgnore
    }
}
