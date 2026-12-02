<?php

declare(strict_types=1);

namespace App\Domain\Import\Lock;

final class ImportDataLockIsAlreadyAcquired extends \RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct(sprintf('Lock "%s" is already acquired.', $name));
    }
}
