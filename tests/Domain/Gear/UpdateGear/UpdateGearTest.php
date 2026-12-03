<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gear\UpdateGear;

use App\Domain\Gear\GearId;
use App\Domain\Gear\UpdateGear\UpdateGear;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UpdateGearTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = UpdateGear::fromPayload(Input::from([
            'gearId' => 'gear-1',
            'name' => 'My custom gear',
            'status' => 'retired',
            'purchasePriceAmount' => '1500.00',
            'purchasePriceCurrency' => 'EUR',
            'notes' => "  Bought in Ghent\nSize 54  ",
        ]));

        $this->assertEquals(GearId::fromUnprefixed('1'), $command->getGearId());
        $this->assertSame('My custom gear', $command->getName());
        $this->assertTrue($command->isRetired());
        $this->assertEquals(Money::EUR(150000), $command->getPurchasePrice());
        $this->assertSame("Bought in Ghent\nSize 54", $command->getNotes());
    }

    public function testFromPayloadDefaultsToActiveWithoutPurchasePrice(): void
    {
        $command = UpdateGear::fromPayload(Input::from([
            'gearId' => 'gear-1',
            'name' => 'My custom gear',
        ]));

        $this->assertFalse($command->isRetired());
        $this->assertNull($command->getPurchasePrice());
        $this->assertNull($command->getNewMediaItem());
        $this->assertNull($command->getRemovedMediaItem());
    }

    public function testFromPayloadWithNewMediaItem(): void
    {
        $command = UpdateGear::fromPayload(Input::from([
            'gearId' => 'gear-1',
            'name' => 'My custom gear',
            'mediaItem' => json_encode([
                ['status' => 'new', 'filename' => 'gear.png', 'content' => base64_encode('image-content')],
            ]),
        ]));

        $this->assertNotNull($command->getNewMediaItem());
        $this->assertSame('gear.png', (string) $command->getNewMediaItem()->getFilename());
        $this->assertNull($command->getRemovedMediaItem());
    }

    public function testFromPayloadWithRemovedMediaItem(): void
    {
        $command = UpdateGear::fromPayload(Input::from([
            'gearId' => 'gear-1',
            'name' => 'My custom gear',
            'mediaItem' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-old'],
            ]),
        ]));

        $this->assertNull($command->getNewMediaItem());
        $this->assertNotNull($command->getRemovedMediaItem());
        $this->assertEquals(MediaItemId::fromString('mediaItem-old'), $command->getRemovedMediaItem()->getId());
    }

    public function testFromPayloadTrimsName(): void
    {
        $command = UpdateGear::fromPayload(Input::from([
            'gearId' => 'gear-1',
            'name' => '  My custom gear  ',
        ]));

        $this->assertSame('My custom gear', $command->getName());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        UpdateGear::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        yield 'missing gearId' => [
            ['name' => 'My custom gear'],
            'A "gearId" is required.',
        ];

        yield 'missing name' => [
            ['gearId' => 'gear-1'],
            'A "name" is required.',
        ];

        yield 'empty name' => [
            ['gearId' => 'gear-1', 'name' => '   '],
            'A "name" is required.',
        ];

        yield 'invalid status' => [
            ['gearId' => 'gear-1', 'name' => 'My custom gear', 'status' => 'not-a-status'],
            'The status is invalid.',
        ];

        yield 'invalid purchase price' => [
            ['gearId' => 'gear-1', 'name' => 'My custom gear', 'purchasePriceAmount' => 'not-a-number'],
            'The purchase price is invalid.',
        ];

        yield 'invalid notes' => [
            ['gearId' => 'gear-1', 'name' => 'My custom gear', 'notes' => ['not-a-string']],
            '"notes" must be a string.',
        ];
    }
}
