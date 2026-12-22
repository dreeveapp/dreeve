<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

interface AutomationCounterRepository
{
    public function add(AutomationCounter $counter): void;

    public function update(AutomationCounter $counter): void;

    public function delete(AutomationCounterId $id): void;

    public function find(AutomationCounterId $id): AutomationCounter;

    public function findByName(string $name): ?AutomationCounter;

    /**
     * @return list<AutomationCounter>
     */
    public function findAll(): array;

    public function incrementAndGetNextValue(AutomationCounterId $id): int;
}
