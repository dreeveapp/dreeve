<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class LogFile
{
    private const int TAIL_SIZE_IN_BYTES = 512 * 1024;

    private function __construct(
        private LogChannel $channel,
        private SerializableDateTime $date,
        private string $path,
        private int $sizeInBytes,
    ) {
    }

    public static function create(
        LogChannel $channel,
        SerializableDateTime $date,
        string $path,
        int $sizeInBytes,
    ): self {
        return new self(
            channel: $channel,
            date: $date,
            path: $path,
            sizeInBytes: $sizeInBytes,
        );
    }

    public function getChannel(): LogChannel
    {
        return $this->channel;
    }

    public function getDate(): SerializableDateTime
    {
        return $this->date;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getFilename(): string
    {
        return basename($this->path);
    }

    public function getSizeInBytes(): int
    {
        return $this->sizeInBytes;
    }

    public function isLargerThanTailSize(): bool
    {
        return $this->sizeInBytes > self::TAIL_SIZE_IN_BYTES;
    }

    public function getTailOffsetInBytes(): int
    {
        return max(0, $this->sizeInBytes - self::TAIL_SIZE_IN_BYTES);
    }
}
