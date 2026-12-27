<?php

declare(strict_types=1);

namespace App\Application\Import;

final class FailedFileImports implements \Countable
{
    /** @var int<0, max> */
    private int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    /**
     * @return int<0, max>
     */
    public function count(): int
    {
        return $this->count;
    }
}
