<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\UpdateActivity;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\UpdateActivity\UpdateActivity;
use App\Domain\Activity\WorkoutType;
use App\Domain\Gear\GearId;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UpdateActivityTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Run',
            'workoutType' => 'race',
            'description' => 'A nice run',
            'deviceName' => 'Garmin Edge',
            'gearId' => 'gear-1',
            'calories' => '500',
            'isCommute' => 'true',
            'isGroupActivity' => 'true',
            'excludedFrom' => ['peakPowerOutputs' => 'true'],
        ]));

        $this->assertEquals(ActivityId::fromUnprefixed('1'), $command->getActivityId());
        $this->assertEquals(ActivityName::fromString('My custom activity'), $command->getName());
        $this->assertSame(SportType::RUN, $command->getSportType());
        $this->assertSame(WorkoutType::RACE, $command->getWorkoutType());
        $this->assertSame('A nice run', $command->getDescription());
        $this->assertSame('Garmin Edge', $command->getDeviceName());
        $this->assertEquals(GearId::fromUnprefixed('1'), $command->getGearId());
        $this->assertSame(500, $command->getCalories());
        $this->assertTrue($command->isCommute());
        $this->assertTrue($command->isGroupActivity());
        $this->assertEquals(ActivityExclusions::fromArray([ActivityExclusion::PEAK_POWER_OUTPUTS]), $command->getExcludedFrom());
    }

    public function testFromPayloadWithoutImagesKeyLeavesImagesUntouched(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Ride',
        ]));

        $this->assertSame([], $command->getNewMediaItems());
        $this->assertSame([], $command->getRemovedMediaItems());
        $this->assertEquals(ActivityExclusions::empty(), $command->getExcludedFrom());
    }

    public function testFromPayloadWithEmptyImages(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Ride',
            'mediaItems' => '[]',
        ]));

        $this->assertSame([], $command->getNewMediaItems());
        $this->assertSame([], $command->getRemovedMediaItems());
    }

    public function testFromPayloadParsesNewAndRemovedMediaItemsAndIgnoresUnchanged(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Ride',
            'mediaItems' => json_encode([
                ['status' => 'new', 'filename' => 'photo.jpg', 'content' => base64_encode('binary-content')],
                ['status' => 'unchanged', 'id' => 'mediaItem-existing'],
                ['status' => 'removed', 'id' => 'mediaItem-gone'],
            ]),
        ]));

        $newMediaItems = $command->getNewMediaItems();
        $this->assertCount(1, $newMediaItems);
        $this->assertSame('jpg', $newMediaItems[0]->getFilename()->getExtension());
        $this->assertSame('binary-content', $newMediaItems[0]->getContent());

        $removedMediaItems = $command->getRemovedMediaItems();
        $this->assertCount(1, $removedMediaItems);
        $this->assertEquals(MediaItemId::fromString('mediaItem-gone'), $removedMediaItems[0]->getId());
    }

    #[DataProvider('provideInvalidImagePayloads')]
    public function testFromPayloadThrowsOnInvalidImagePayload(mixed $images, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Ride',
            'mediaItems' => $images,
        ]));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidImagePayloads(): iterable
    {
        yield 'new image with an unsupported file type' => [
            json_encode([
                ['status' => 'new', 'filename' => 'malware.php', 'content' => base64_encode('binary-content')],
            ]),
            'Unsupported image file type.',
        ];

        yield 'new image with invalid base64 content' => [
            json_encode([
                ['status' => 'new', 'filename' => 'photo.jpg', 'content' => 'not-valid-base64!!!'],
            ]),
            'A new image has invalid "content".',
        ];

        yield 'image with an unknown status' => [
            json_encode([
                ['status' => 'whatever'],
            ]),
            'Each image requires a valid "status".',
        ];

        yield 'images is not a string' => [
            ['not', 'a', 'string'],
            'The "mediaItems" field is invalid.',
        ];

        yield 'images does not decode to an array' => [
            '123',
            'The "mediaItems" field is invalid.',
        ];

        yield 'new image missing filename and content' => [
            json_encode([
                ['status' => 'new'],
            ]),
            'A new image requires a "filename" and "content".',
        ];

        yield 'removed image missing id' => [
            json_encode([
                ['status' => 'removed'],
            ]),
            'A removed image requires an "id".',
        ];

        yield 'removed image with an invalid id' => [
            json_encode([
                ['status' => 'removed', 'id' => 'activityImage-1'],
            ]),
            'A removed image has an invalid "id".',
        ];
    }

    public function testFromPayloadWithEmptyOptionalFields(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My custom activity',
            'sportType' => 'Ride',
            'workoutType' => '',
            'description' => '   ',
            'deviceName' => '',
            'gearId' => '',
            'calories' => '',
        ]));

        $this->assertNull($command->getWorkoutType());
        $this->assertNull($command->getDescription());
        $this->assertNull($command->getDeviceName());
        $this->assertNull($command->getGearId());
        $this->assertNull($command->getCalories());
        $this->assertFalse($command->isCommute());
        $this->assertFalse($command->isGroupActivity());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidScalarFieldPayloads')]
    public function testFromPayloadThrowsOnInvalidScalarFieldPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        UpdateActivity::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidScalarFieldPayloads(): iterable
    {
        yield 'missing sportType' => [
            ['activityId' => 'activity-1', 'name' => 'My custom activity'],
            'A valid "sportType" is required.',
        ];

        yield 'invalid sportType' => [
            ['activityId' => 'activity-1', 'name' => 'My custom activity', 'sportType' => 'NotARealSport'],
            'A valid "sportType" is required.',
        ];

        yield 'invalid workoutType' => [
            ['activityId' => 'activity-1', 'name' => 'My custom activity', 'sportType' => 'Ride', 'workoutType' => 'NotARealWorkout'],
            'The "workoutType" is invalid.',
        ];

        yield 'missing activityId' => [
            ['name' => 'My custom activity'],
            'An "activityId" is required.',
        ];

        yield 'missing name' => [
            ['activityId' => 'activity-1'],
            'A "name" is required.',
        ];

        yield 'empty name' => [
            ['activityId' => 'activity-1', 'name' => '   ', 'sportType' => 'Ride'],
            'A "name" is required.',
        ];

        yield 'non numeric calories' => [
            ['activityId' => 'activity-1', 'name' => 'My custom activity', 'sportType' => 'Ride', 'calories' => 'a lot'],
            'The "calories" must be a positive number.',
        ];

        yield 'negative calories' => [
            ['activityId' => 'activity-1', 'name' => 'My custom activity', 'sportType' => 'Ride', 'calories' => '-1'],
            'The "calories" must be a positive number.',
        ];
    }

    public function testFromPayloadTrimsName(): void
    {
        $command = UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => '  My custom activity  ',
            'sportType' => 'Ride',
        ]));

        $this->assertEquals(ActivityName::fromString('My custom activity'), $command->getName());
    }
}
