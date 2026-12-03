<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gear\DeleteGear;

use App\Domain\Gear\DeleteGear\DeleteGear;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DeleteGearTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = DeleteGear::fromPayload(Input::from([
            'gearId' => '  gear-1  ',
        ]));

        $this->assertSame('gear-1', (string) $command->getGearId());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[TestWith([[]])]
    #[TestWith([['gearId' => '   ']])]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('A "gearId" is required.'));

        DeleteGear::fromPayload(Input::from($payload));
    }
}
