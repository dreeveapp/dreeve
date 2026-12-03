<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\ManuallyCreateActivity;

use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ManuallyCreateActivity\ManuallyCreateActivity;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Domain\Gear\GearId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ManuallyCreateActivityTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = ManuallyCreateActivity::fromPayload(Input::from([
            'name' => '  My manual activity  ',
            'description' => 'A nice run',
            'sportType' => 'Run',
            'workoutType' => 'race',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['hours' => '1', 'minutes' => '2', 'seconds' => '3'],
            'distance' => '10.5',
            'elevation' => '120',
            'calories' => '750',
            'averageHeartRate' => '142.6',
            'maxHeartRate' => '171',
            'gearId' => 'gear-1',
            'isCommute' => 'true',
            'isGroupActivity' => 'true',
        ]));

        $this->assertEquals(ActivityName::fromString('My manual activity'), $command->getName());
        $this->assertSame('A nice run', $command->getDescription());
        $this->assertSame(SportType::RUN, $command->getSportType());
        $this->assertSame(WorkoutType::RACE, $command->getWorkoutType());
        $this->assertEquals(SerializableDateTime::fromString('2023-10-17 16:15:00'), $command->getStartDateTime());
        $this->assertSame(3723, $command->getDurationInSeconds());
        $this->assertSame(10.5, $command->getDistance());
        $this->assertSame(120.0, $command->getElevation());
        $this->assertEquals(GearId::fromUnprefixed('1'), $command->getGearId());
        $this->assertSame(750, $command->getCalories());
        $this->assertSame(143, $command->getAverageHeartRate());
        $this->assertSame(171, $command->getMaxHeartRate());
        $this->assertTrue($command->isCommute());
        $this->assertTrue($command->isGroupActivity());
        $this->assertSame([], $command->getNewMediaItems());
    }

    public function testFromPayloadKeepsTheSecondsOfTheStartDateTime(): void
    {
        $command = ManuallyCreateActivity::fromPayload(Input::from([
            ...$this->validPayload(),
            'startDateTime' => '2023-10-17T16:15:32',
        ]));

        $this->assertEquals(SerializableDateTime::fromString('2023-10-17 16:15:32'), $command->getStartDateTime());
    }

    public function testFromPayloadWithEmptyOptionalFields(): void
    {
        $command = ManuallyCreateActivity::fromPayload(Input::from([
            ...$this->validPayload(),
            'description' => '   ',
            'gearId' => '',
            'elevation' => '',
            'calories' => '',
            'averageHeartRate' => '',
            'maxHeartRate' => ' ',
            'workoutType' => '',
        ]));

        $this->assertNull($command->getDescription());
        $this->assertNull($command->getGearId());
        $this->assertNull($command->getCalories());
        $this->assertNull($command->getAverageHeartRate());
        $this->assertNull($command->getMaxHeartRate());
        $this->assertNull($command->getWorkoutType());
        $this->assertSame(0.0, $command->getElevation());
        $this->assertFalse($command->isCommute());
        $this->assertFalse($command->isGroupActivity());
    }

    public function testFromPayloadWithPartialDuration(): void
    {
        $command = ManuallyCreateActivity::fromPayload(Input::from([
            ...$this->validPayload(),
            'duration' => ['minutes' => '50'],
        ]));

        $this->assertSame(3000, $command->getDurationInSeconds());
    }

    public function testFromPayloadParsesNewMediaItems(): void
    {
        $command = ManuallyCreateActivity::fromPayload(Input::from([
            ...$this->validPayload(),
            'mediaItems' => json_encode([
                ['status' => 'new', 'filename' => 'photo.jpg', 'content' => base64_encode('binary-content')],
            ]),
        ]));

        $newMediaItems = $command->getNewMediaItems();
        $this->assertCount(1, $newMediaItems);
        $this->assertSame('jpg', $newMediaItems[0]->getFilename()->getExtension());
        $this->assertSame('binary-content', $newMediaItems[0]->getContent());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        ManuallyCreateActivity::fromPayload(Input::from([...$this->validPayload(), ...$payload]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        yield 'missing name' => [['name' => null], 'A "name" is required.'];
        yield 'empty name' => [['name' => '   '], 'A "name" is required.'];
        yield 'missing sportType' => [['sportType' => null], 'A valid "sportType" is required.'];
        yield 'invalid sportType' => [['sportType' => 'NotARealSport'], 'A valid "sportType" is required.'];
        yield 'invalid workoutType' => [['workoutType' => 'NotARealWorkout'], 'The "workoutType" is invalid.'];
        yield 'missing startDateTime' => [['startDateTime' => null], 'A "startDateTime" is required.'];
        yield 'malformed startDateTime' => [['startDateTime' => '17-10-2023 16:15'], 'The "startDateTime" is invalid.'];
        yield 'non existing startDateTime' => [['startDateTime' => '2023-02-31T16:15'], 'The "startDateTime" is invalid.'];
        yield 'missing duration' => [['duration' => null], 'A "duration" is required.'];
        yield 'zero duration' => [['duration' => ['hours' => 0, 'minutes' => 0, 'seconds' => 0]], 'The duration must be greater than zero.'];
        yield 'negative duration' => [['duration' => ['minutes' => -10]], 'The duration must consist of positive whole numbers.'];
        yield 'fractional duration' => [['duration' => ['minutes' => 1.5]], 'The duration must consist of positive whole numbers.'];
        yield 'non numeric duration' => [['duration' => ['minutes' => 'ten']], 'The duration must consist of positive whole numbers.'];
        yield 'negative distance' => [['distance' => '-1'], 'The "distance" must be a positive number.'];
        yield 'non numeric distance' => [['distance' => 'far'], 'The "distance" must be a positive number.'];
        yield 'negative elevation' => [['elevation' => '-1'], 'The "elevation" must be a positive number.'];
        yield 'zero averageHeartRate' => [['averageHeartRate' => '0'], 'The "averageHeartRate" must be a number greater than zero.'];
        yield 'non numeric averageHeartRate' => [['averageHeartRate' => 'fast'], 'The "averageHeartRate" must be a number greater than zero.'];
        yield 'negative maxHeartRate' => [['maxHeartRate' => '-1'], 'The "maxHeartRate" must be a number greater than zero.'];
        yield 'maxHeartRate lower than averageHeartRate' => [['averageHeartRate' => '150', 'maxHeartRate' => '140'], 'The "maxHeartRate" cannot be lower than the "averageHeartRate".'];
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'name' => 'My manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['hours' => 0, 'minutes' => 50, 'seconds' => 0],
            'distance' => '10',
            'elevation' => '120',
        ];
    }
}
