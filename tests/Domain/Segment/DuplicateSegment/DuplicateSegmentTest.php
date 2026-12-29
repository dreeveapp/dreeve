<?php

declare(strict_types=1);

namespace App\Tests\Domain\Segment\DuplicateSegment;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Segment\DuplicateSegment\DuplicateSegment;
use App\Domain\Segment\SegmentId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\String\Name;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

class DuplicateSegmentTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => '  Kwaremont  ',
            'sportType' => 'Run',
            'isFavourite' => 'true',
        ]));

        $this->assertEquals(SegmentId::fromUnprefixed('1'), $command->getSegmentId());
        $this->assertEquals(Name::fromString('Kwaremont'), $command->getName());
        $this->assertSame(SportType::RUN, $command->getSportType());
        $this->assertTrue($command->isFavourite());
        $this->assertEquals(
            new TranslatableMessage('The segment has been created. Its efforts will show up after the next import run.', domain: 'admin'),
            $command->getFlashMessage(),
        );
    }

    public function testFromPayloadDefaultsToNotFavourite(): void
    {
        $command = DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => 'Kwaremont',
            'sportType' => 'Run',
        ]));

        $this->assertFalse($command->isFavourite());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedReason): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedReason));

        DuplicateSegment::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        $valid = ['segmentId' => 'segment-1', 'name' => 'Kwaremont', 'sportType' => 'Run'];

        yield 'missing segment' => [array_diff_key($valid, ['segmentId' => true]), 'A "segmentId" is required.'];
        yield 'missing name' => [array_diff_key($valid, ['name' => true]), 'A "name" is required.'];
        yield 'missing sport type' => [array_diff_key($valid, ['sportType' => true]), 'A valid "sportType" is required.'];
        yield 'unknown sport type' => [[...$valid, 'sportType' => 'Teleporting'], 'A valid "sportType" is required.'];
        yield 'sport type without distance and elevation' => [[...$valid, 'sportType' => 'Yoga'], 'A valid "sportType" is required.'];
    }
}
