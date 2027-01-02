<?php

declare(strict_types=1);

namespace App\Domain\Import\Lock;

final class ImportDataLockIsAlreadyAcquired extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Lock "import_data" is already acquired.');
    }
}
