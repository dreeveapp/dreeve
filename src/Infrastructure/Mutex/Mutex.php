<?php

declare(strict_types=1);

namespace App\Infrastructure\Mutex;

use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Time\Clock\Clock;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Time\Duration;

final class Mutex
{
    /** @var array<string, bool> */
    private static array $shutdownRegistered = [];
    private static ?string $ownerToken = null;

    private const string HEARTBEAT_KEY = 'heartbeat';
    private const string LOCK_ACQUIRED_BY_KEY = 'lockAcquiredBy';
    private const string OWNER_TOKEN_KEY = 'ownerToken';

    public function __construct(
        private readonly Connection $connection,
        private readonly Clock $clock,
        private readonly LockName $lockName,
    ) {
    }

    public function acquireLock(string $lockAcquiredBy): void
    {
        self::$ownerToken ??= bin2hex(random_bytes(16));
        $now = $this->clock->now()->getTimestamp();

        $this->connection->beginTransaction();

        $row = $this->connection->fetchOne(
            'SELECT `value` FROM KeyValue WHERE `key` = :key',
            ['key' => $this->lockName->key()]
        );

        if (false === $row) {
            $this->updateLockRow(
                timestamp: $now,
                lockAcquiredBy: $lockAcquiredBy)
            ;
            $this->connection->commit();

            // Register release on shutdown.
            $this->registerShutdownOnce();

            return;
        }

        $data = Json::decode($row);
        $heartbeat = $data[self::HEARTBEAT_KEY] ?? null;
        $isStale = $now - $heartbeat > Duration::fromMinutes(20)->seconds;

        if ($isStale) {
            $this->updateLockRow(
                timestamp: $now,
                lockAcquiredBy: $lockAcquiredBy
            );
            $this->connection->commit();
            // Register release on shutdown.
            $this->registerShutdownOnce();

            return;
        }

        $this->connection->rollBack();
        throw new LockIsAlreadyAcquired(name: $this->lockName->value, lockAcquiredBy: $data[self::LOCK_ACQUIRED_BY_KEY]);
    }

    public function heartbeat(): void
    {
        $numberOfUpdatedRows = $this->connection->executeStatement(
            <<<SQL
            UPDATE KeyValue
            SET value = JSON_SET(value, '$.heartbeat', :heartbeat)
            WHERE `key` = :key AND JSON_EXTRACT(value, '$.ownerToken') = :ownerToken
            SQL,
            [
                'heartbeat' => $this->clock->now()->getTimestamp(),
                'key' => $this->lockName->key(),
                'ownerToken' => self::$ownerToken,
            ],
            [
                'heartbeat' => ParameterType::INTEGER,
            ]
        );

        if (0 === $numberOfUpdatedRows) {
            throw new \RuntimeException(sprintf('Cannot heartbeat: lock "%s" is not held by this process', $this->lockName->value));
        }
    }

    public function releaseLock(): void
    {
        $this->connection->executeStatement(
            <<<SQL
            DELETE FROM KeyValue
            WHERE `key` = :key AND JSON_EXTRACT(value, '$.ownerToken') = :ownerToken
            SQL,
            [
                'key' => $this->lockName->key(),
                'ownerToken' => self::$ownerToken,
            ]
        );
    }

    public function forceReleaseLock(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM KeyValue WHERE `key` = :key',
            ['key' => $this->lockName->key()]
        );
    }

    private function updateLockRow(int $timestamp, string $lockAcquiredBy): void
    {
        $value = Json::encode([
            self::HEARTBEAT_KEY => $timestamp,
            self::LOCK_ACQUIRED_BY_KEY => $lockAcquiredBy,
            self::OWNER_TOKEN_KEY => self::$ownerToken,
        ]);

        $this->connection->executeStatement(
            'INSERT INTO KeyValue (`key`, `value`) VALUES (:key, :value)
             ON CONFLICT(key) DO UPDATE SET value = :value',
            ['key' => $this->lockName->key(), 'value' => $value]
        );
    }

    private function registerShutdownOnce(): void
    {
        if (isset(self::$shutdownRegistered[$this->lockName->value])) {
            return;
        }

        self::$shutdownRegistered[$this->lockName->value] = true;
        if ('test' === $_ENV['APP_ENV']) {
            return;
        }
        register_shutdown_function(fn () => $this->releaseLock()); // @codeCoverageIgnore
    }
}
