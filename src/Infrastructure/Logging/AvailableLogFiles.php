<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Target;

final readonly class AvailableLogFiles
{
    public function __construct(
        #[Target('file.storage')]
        private FilesystemOperator $fileStorage,
    ) {
    }

    /**
     * @return list<LogFile>
     */
    public function findAllFor(LogChannel $channel): array
    {
        $logFiles = [];
        foreach ($this->fileStorage->listContents('logs', false)->sortByPath() as $attributes) {
            if (!$attributes instanceof FileAttributes
                || 1 !== preg_match('/^'.preg_quote($channel->value, '/').'-(\d{4}-\d{2}-\d{2})\.log$/', basename($attributes->path()), $matches)) {
                continue;
            }

            $logFiles[] = LogFile::create(
                channel: $channel,
                date: SerializableDateTime::createFromFormat('!Y-m-d', $matches[1]),
                path: $attributes->path(),
                sizeInBytes: (int) $attributes->fileSize(),
            );
        }

        return array_reverse($logFiles);
    }

    public function findFor(LogChannel $channel, SerializableDateTime $date): LogFile
    {
        return array_find(
            $this->findAllFor($channel),
            static fn (LogFile $logFile): bool => $logFile->getDate()->format('Y-m-d') === $date->format('Y-m-d'),
        ) ?? throw new EntityNotFound(sprintf('Log file "%s-%s.log" not found', $channel->value, $date->format('Y-m-d')));
    }

    public function readTail(LogFile $logFile): string
    {
        $stream = $this->fileStorage->readStream($logFile->getPath());
        fseek($stream, $logFile->getTailOffsetInBytes());

        return (string) stream_get_contents($stream);
    }

    public function passThrough(LogFile $logFile): void
    {
        fpassthru($this->fileStorage->readStream($logFile->getPath()));
    }
}
