<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Collection\AddActivityCollection;

use App\Domain\Activity\Collection\AddActivityCollection\AddActivityCollection;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddActivityCollectionTest extends TestCase
{
    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        AddActivityCollection::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        yield 'missing id' => [
            ['name' => 'Mallorca', 'type' => 'trip'],
            'An "activityCollectionId" is required.',
        ];

        yield 'missing name' => [
            ['activityCollectionId' => 'activityCollection-1', 'type' => 'trip'],
            'A "name" is required.',
        ];

        yield 'empty name' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => '   ', 'type' => 'trip'],
            'A "name" is required.',
        ];

        yield 'missing type' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca'],
            'The type is invalid.',
        ];

        yield 'invalid type' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'training-camp'],
            'The type is invalid.',
        ];

        yield 'race distance not a number' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Marathon', 'type' => 'race', 'raceDistance' => 'marathon', 'raceDistanceUnit' => 'km'],
            'The "raceDistance" must be a number greater than 0.',
        ];

        yield 'race distance of zero' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Marathon', 'type' => 'race', 'raceDistance' => '0', 'raceDistanceUnit' => 'km'],
            'The "raceDistance" must be a number greater than 0.',
        ];

        yield 'invalid race distance unit' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Marathon', 'type' => 'race', 'raceDistance' => '42.195', 'raceDistanceUnit' => 'm'],
            'The "raceDistanceUnit" is invalid.',
        ];

        yield 'activity ids not a list' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIds' => 'activity-1'],
            'The "activityIds" must be a list.',
        ];

        yield 'invalid activity id' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIds' => ['activity-1', 'segment-2']],
            'The "activityIds" contain an invalid activity id.',
        ];

        yield 'unsupported cover image type' => [
            [
                'activityCollectionId' => 'activityCollection-1',
                'name' => 'Mallorca',
                'type' => 'trip',
                'coverMediaItem' => json_encode([
                    ['status' => 'new', 'filename' => 'cover.gif', 'content' => base64_encode('image-content')],
                ]),
            ],
            'Unsupported image file type.',
        ];
    }
}
