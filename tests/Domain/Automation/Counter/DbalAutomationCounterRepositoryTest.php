<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation\Counter;

use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\DbalAutomationCounterRepository;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class DbalAutomationCounterRepositoryTest extends TestCase
{
    public function testCounterValuesPersistAndIncrementAtomically(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE AutomationCounter (
            counterId VARCHAR(64) NOT NULL PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            currentValue INTEGER NOT NULL DEFAULT 0,
            userContext VARCHAR(255) NOT NULL,
            CONSTRAINT UNIQ_AutomationCounter_userContext_name UNIQUE (userContext, name),
            CONSTRAINT CHK_AutomationCounter_currentValue CHECK (currentValue >= 0),
            CONSTRAINT CHK_AutomationCounter_name CHECK (length(name) > 0)
        )');
        $repository = new DbalAutomationCounterRepository($connection);
        $id = AutomationCounterId::fromString('counter-123');
        $repository->add(AutomationCounter::create($id, 'Trips', 0));

        $this->assertSame(1, $repository->incrementAndGetNextValue($id));
        $this->assertSame(1, $repository->find($id)->getCurrentValue());

        $repository->update($repository->find($id)->withState('Commutes', 4));
        $this->assertSame('Commutes', $repository->findByName('Commutes')?->getName());
        $this->assertSame(4, $repository->find($id)->getCurrentValue());

        $repository->delete($id);
        $this->assertSame([], $repository->findAll());

        $connection->close();
    }
}
