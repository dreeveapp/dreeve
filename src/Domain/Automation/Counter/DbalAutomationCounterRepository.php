<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\Repository\DbalRepository;

final readonly class DbalAutomationCounterRepository extends DbalRepository implements AutomationCounterRepository
{
    private const string USER_CONTEXT = 'installation_admin';

    public function add(AutomationCounter $counter): void
    {
        $this->connection->insert('AutomationCounter', [
            'counterId' => (string) $counter->getId(),
            'name' => $counter->getName(),
            'currentValue' => $counter->getCurrentValue(),
            'userContext' => self::USER_CONTEXT,
        ]);
    }

    public function update(AutomationCounter $counter): void
    {
        $this->connection->executeStatement(
            'UPDATE AutomationCounter
             SET name = :name, currentValue = :currentValue
             WHERE counterId = :counterId AND userContext = :userContext',
            [
                'counterId' => (string) $counter->getId(),
                'name' => $counter->getName(),
                'currentValue' => $counter->getCurrentValue(),
                'userContext' => self::USER_CONTEXT,
            ],
        );
    }

    public function delete(AutomationCounterId $id): void
    {
        $this->connection->executeStatement(
            'DELETE FROM AutomationCounter WHERE counterId = :counterId AND userContext = :userContext',
            [
                'counterId' => (string) $id,
                'userContext' => self::USER_CONTEXT,
            ],
        );
    }

    public function find(AutomationCounterId $id): AutomationCounter
    {
        $result = $this->connection->executeQuery(
            'SELECT * FROM AutomationCounter WHERE counterId = :counterId AND userContext = :userContext',
            [
                'counterId' => (string) $id,
                'userContext' => self::USER_CONTEXT,
            ],
        )->fetchAssociative();

        if (false === $result) {
            throw new EntityNotFound(sprintf('Automation counter "%s" not found', $id));
        }

        return $this->hydrate($result);
    }

    public function findByName(string $name): ?AutomationCounter
    {
        $result = $this->connection->executeQuery(
            'SELECT * FROM AutomationCounter WHERE name = :name AND userContext = :userContext',
            [
                'name' => trim($name),
                'userContext' => self::USER_CONTEXT,
            ],
        )->fetchAssociative();

        return false === $result ? null : $this->hydrate($result);
    }

    public function findAll(): array
    {
        $results = $this->connection->executeQuery(
            'SELECT * FROM AutomationCounter WHERE userContext = :userContext ORDER BY name',
            ['userContext' => self::USER_CONTEXT],
        )->fetchAllAssociative();

        return array_map($this->hydrate(...), $results);
    }

    public function incrementAndGetNextValue(AutomationCounterId $id): int
    {
        $value = $this->connection->executeQuery(
            'UPDATE AutomationCounter
             SET currentValue = currentValue + 1
             WHERE counterId = :counterId AND userContext = :userContext
             RETURNING currentValue',
            [
                'counterId' => (string) $id,
                'userContext' => self::USER_CONTEXT,
            ],
        )->fetchOne();

        if (false === $value) {
            throw new EntityNotFound(sprintf('Automation counter "%s" not found', $id));
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function hydrate(array $result): AutomationCounter
    {
        return AutomationCounter::fromState(
            id: AutomationCounterId::fromString((string) $result['counterId']),
            name: (string) $result['name'],
            currentValue: (int) $result['currentValue'],
        );
    }
}
