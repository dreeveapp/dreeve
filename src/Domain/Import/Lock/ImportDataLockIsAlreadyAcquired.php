<?php

declare(strict_types=1);

namespace App\Domain\Import\Lock;

final class ImportDataLockIsAlreadyAcquired extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Lock "importData" is already acquired.');
    }
}
