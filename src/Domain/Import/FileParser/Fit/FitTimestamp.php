<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Fit;

use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Infrastructure\ValueObject\Time\SerializableTimezone;

final readonly class FitTimestamp
{
    // Seconds between the Unix epoch and the FIT epoch (1989-12-31 00:00:00 UTC).
    // FIT timestamps are stored as seconds since the FIT epoch.
    private const int FIT_EPOCH_OFFSET = 631065600;

    private function __construct(
        private int $seconds,
    ) {
    }

    public static function fromSeconds(int $seconds): self
    {
        return new self($seconds);
    }

    public function toSerializableDateTime(SerializableTimezone $timezone): SerializableDateTime
    {
        return SerializableDateTime::fromTimestamp(self::FIT_EPOCH_OFFSET + $this->seconds)->toTimezone($timezone);
    }
}
