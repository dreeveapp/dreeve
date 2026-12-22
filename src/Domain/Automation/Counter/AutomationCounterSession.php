<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

final class AutomationCounterSession
{
    /** @var array<string, int> */
    private array $resolvedValues = [];

    public function __construct(
        private readonly AutomationCounterRepository $repository,
        private readonly bool $persistIncrements,
    ) {
    }

    public function resolve(AutomationCounterId $id): string
    {
        $key = (string) $id;
        if (array_key_exists($key, $this->resolvedValues)) {
            return (string) $this->resolvedValues[$key];
        }

        $value = $this->persistIncrements
            ? $this->repository->incrementAndGetNextValue($id)
            : $this->repository->find($id)->getCurrentValue() + 1;

        $this->resolvedValues[$key] = $value;

        return (string) $value;
    }
}
