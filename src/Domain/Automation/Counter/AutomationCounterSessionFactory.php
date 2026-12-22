<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

final readonly class AutomationCounterSessionFactory
{
    public function __construct(
        private AutomationCounterRepository $repository,
    ) {
    }

    public function create(bool $persistIncrements): AutomationCounterSession
    {
        return new AutomationCounterSession($this->repository, $persistIncrements);
    }
}
