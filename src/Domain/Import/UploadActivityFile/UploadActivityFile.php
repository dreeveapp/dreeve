<?php

declare(strict_types=1);

namespace App\Domain\Import\UploadActivityFile;

use App\Domain\Import\ActivityFileName;
use App\Domain\Import\InvalidActivityFileName;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;

#[SuppressesFlashMessage]
final readonly class UploadActivityFile extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private ActivityFileName $filename,
        private string $contents,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $filename = Input::from($payload)->string('filename');
        $content = $payload['content'] ?? null;
        if (null === $filename || !is_string($content)) {
            throw CouldNotDeserializeCommand::invalidPayload('A "filename" and "content" are required.');
        }

        try {
            $filename = ActivityFileName::fromString($filename);
        } catch (InvalidActivityFileName $e) {
            throw CouldNotDeserializeCommand::invalidPayload($e->getMessage());
        }

        $contents = base64_decode($content, strict: true);
        if (false === $contents || '' === $contents) {
            throw CouldNotDeserializeCommand::invalidPayload('The file content must be valid, non-empty base64.');
        }

        return new self(
            filename: $filename,
            contents: $contents,
        );
    }

    public static function fromFile(string $filename, string $contents): self
    {
        return new self(
            filename: ActivityFileName::fromString($filename),
            contents: $contents,
        );
    }

    public function getFilename(): ActivityFileName
    {
        return $this->filename;
    }

    public function getContents(): string
    {
        return $this->contents;
    }
}
