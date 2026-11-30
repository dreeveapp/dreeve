<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser;

final class CouldNotParseActivityFile extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly RawActivityFile $activityFile,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(message: $message, previous: $previous);
    }

    public function getActivityFile(): RawActivityFile
    {
        return $this->activityFile;
    }
}
