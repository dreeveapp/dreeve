<?php

declare(strict_types=1);

namespace App\Tests\Domain\Import\DeleteFileImport;

use App\Domain\Import\DeleteFileImport\DeleteFileImport;
use App\Domain\Import\FileImportId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DeleteFileImportTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = DeleteFileImport::fromPayload(Input::from([
            'fileImportId' => (string) FileImportId::fromUnprefixed('abc'),
        ]));

        $this->assertEquals(
            FileImportId::fromUnprefixed('abc'),
            $command->getFileImportId(),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[TestWith([[]])]
    #[TestWith([['fileImportId' => ['nope']]])]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('A "fileImportId" is required.'));

        DeleteFileImport::fromPayload(Input::from($payload));
    }
}
