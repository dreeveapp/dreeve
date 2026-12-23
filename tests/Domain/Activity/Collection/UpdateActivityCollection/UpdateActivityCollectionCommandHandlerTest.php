<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Collection\UpdateActivityCollection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\Collection\UpdateActivityCollection\UpdateActivityCollection;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Domain\Media\MediaItems;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Collection\ActivityCollectionBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use PHPUnit\Framework\Attributes\DataProvider;

class UpdateActivityCollectionCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        foreach ([
            '1' => '2025-06-01 08:00:00',
            '2' => '2025-06-02 08:00:00',
            '3' => '2025-06-11 08:00:00',
            'before-range' => '2025-06-09 23:59:59',
            'range-start' => '2025-06-10 00:00:00',
            'range-end' => '2025-06-12 23:59:59',
            'after-range' => '2025-06-13 00:00:00',
        ] as $activityId => $startDateTime) {
            $activityRepository->add(ActivityWithRawData::fromState(ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                ->withStartDateTime(SerializableDateTime::fromString($startDateTime))
                ->build(), []));
        }
        $fileStorage = $this->getContainer()->get('file.storage');
        $fileStorage->write('activity-collections/old.jpg', 'old-content');
        $mediaItemRepository = $this->getContainer()->get(MediaItemRepository::class);
        $mediaItemRepository->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('old'))
            ->withPath(MediaItemPath::fromString('activity-collections/old.jpg'))
            ->build());
        $activityCollectionRepository = $this->getContainer()->get(ActivityCollectionRepository::class);
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->withName('Mallorca')
            ->withDescription('Spring cycling week')
            ->withType(ActivityCollectionType::TRIP)
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('1'), ActivityId::fromUnprefixed('2')]))
            ->withCoverMediaItemId(MediaItemId::fromUnprefixed('old'))
            ->build());

        $this->getContainer()->get(CommandBus::class)->dispatch(UpdateActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => '  Transalp 2025  ',
            'type' => 'race',
            'raceDistance' => '42.195',
            'raceDistanceUnit' => 'km',
            'description' => '   ',
            'activityIds' => ['activity-3', 'activity-3'],
            'activityIdToAdd' => 'Col du Tourmalet (activity-2)',
            'addActivitiesBy' => 'activity',
            'useRouteMapAsCover' => 'true',
            'coverMediaItem' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-old'],
            ]),
        ])));

        $activityCollection = $activityCollectionRepository->find(ActivityCollectionId::fromUnprefixed('1'));
        $this->assertSame('Transalp 2025', $activityCollection->getName());
        $this->assertNull($activityCollection->getDescription());
        $this->assertSame(ActivityCollectionType::RACE, $activityCollection->getType());
        $this->assertEquals(Kilometer::from(42.195), $activityCollection->getRaceDistance());
        $this->assertEquals(
            ActivityIds::fromArray([ActivityId::fromUnprefixed('3'), ActivityId::fromUnprefixed('2')]),
            $activityCollection->getActivityIds(),
        );
        $this->assertNull($activityCollection->getCoverMediaItemId());
        $this->assertTrue($activityCollection->useRouteMapAsCover());
        $this->assertFalse($fileStorage->fileExists('activity-collections/old.jpg'));
        $this->assertTrue($mediaItemRepository->findByIds(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('old')]))->isEmpty());

        $this->getContainer()->get(CommandBus::class)->dispatch(UpdateActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => 'Transalp 2025',
            'type' => 'event',
            'raceDistance' => '42.195',
            'raceDistanceUnit' => 'km',
            'activityIds' => ['activity-3', 'activity-2'],
            'activityIdToAdd' => '',
            'addActivitiesFrom' => '2025-06-10',
            'addActivitiesTill' => '2025-06-12',
        ])));

        $activityCollection = $activityCollectionRepository->find(ActivityCollectionId::fromUnprefixed('1'));
        $this->assertEquals(
            ActivityIds::fromArray([
                ActivityId::fromUnprefixed('3'),
                ActivityId::fromUnprefixed('2'),
                ActivityId::fromUnprefixed('range-end'),
                ActivityId::fromUnprefixed('range-start'),
            ]),
            $activityCollection->getActivityIds(),
        );
        $this->assertFalse($activityCollection->useRouteMapAsCover());
        $this->assertNull($activityCollection->getRaceDistance());
    }

    public function testHandleReplacesTheCoverImage(): void
    {
        $fileStorage = $this->getContainer()->get('file.storage');
        $fileStorage->write('activity-collections/old.jpg', 'old-content');
        $mediaItemRepository = $this->getContainer()->get(MediaItemRepository::class);
        $mediaItemRepository->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('old'))
            ->withPath(MediaItemPath::fromString('activity-collections/old.jpg'))
            ->build());
        $activityCollectionRepository = $this->getContainer()->get(ActivityCollectionRepository::class);
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->withCoverMediaItemId(MediaItemId::fromUnprefixed('old'))
            ->build());

        $this->getContainer()->get(CommandBus::class)->dispatch(UpdateActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => 'Mallorca',
            'type' => 'trip',
            'coverMediaItem' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-old'],
                ['status' => 'new', 'filename' => 'new.jpg', 'content' => base64_encode('new-content')],
            ]),
        ])));

        $this->assertEquals(
            MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'),
            $activityCollectionRepository->find(ActivityCollectionId::fromUnprefixed('1'))->getCoverMediaItemId(),
        );
        $this->assertFalse($fileStorage->fileExists('activity-collections/old.jpg'));
        $this->assertSame('new-content', $fileStorage->read('activity-collections/0025176c-5652-11ee-923d-02424dd627d5.jpg'));
        $this->assertEquals(
            MediaItems::fromArray([
                MediaItemBuilder::fromDefaults()
                    ->withMediaItemId(MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'))
                    ->withPath(MediaItemPath::fromString('activity-collections/0025176c-5652-11ee-923d-02424dd627d5.jpg'))
                    ->build(),
            ]),
            $mediaItemRepository->findByIds(MediaItemIds::fromArray([
                MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'),
                MediaItemId::fromUnprefixed('old'),
            ])),
        );
    }

    public function testHandleThrowsWhenActivityCollectionNotFound(): void
    {
        $this->expectExceptionObject(new EntityNotFound('ActivityCollection "activityCollection-999" not found'));

        $this->getContainer()->get(CommandBus::class)->dispatch(UpdateActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-999',
            'name' => 'Mallorca',
            'type' => 'trip',
        ])));
    }

    public function testHandleThrowsWhenAnActivityDoesNotExist(): void
    {
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->build());

        $this->expectExceptionObject(CouldNotProcessCommand::withReason('The selected activity does not exist.'));

        $this->getContainer()->get(CommandBus::class)->dispatch(UpdateActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => 'Mallorca',
            'type' => 'trip',
            'activityIdToAdd' => 'activity-unknown',
        ])));
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        UpdateActivityCollection::fromPayload(Input::from($payload));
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

        yield 'activity ids not a list' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIds' => 'activity-1'],
            'The "activityIds" must be a list.',
        ];

        yield 'activity reference in activity ids' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIds' => ['Col du Tourmalet (activity-2)']],
            'The "activityIds" contain an invalid activity id.',
        ];

        yield 'invalid activity to add' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIdToAdd' => 'Col du Tourmalet'],
            'The "activityIdToAdd" is an invalid activity id.',
        ];

        yield 'activity and date range' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'activityIdToAdd' => 'activity-1', 'addActivitiesFrom' => '2025-06-10', 'addActivitiesTill' => ''],
            'Add one activity or a date range, not both.',
        ];

        yield 'date range without an end date' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'addActivitiesFrom' => '2025-06-10', 'addActivitiesTill' => ''],
            'Fill in both dates to add the activities in a date range.',
        ];

        yield 'date range with an invalid date' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'addActivitiesFrom' => '2025-02-30', 'addActivitiesTill' => '2025-03-02'],
            'Fill in both dates to add the activities in a date range.',
        ];

        yield 'date range ending before it starts' => [
            ['activityCollectionId' => 'activityCollection-1', 'name' => 'Mallorca', 'type' => 'trip', 'addActivitiesFrom' => '2025-06-12', 'addActivitiesTill' => '2025-06-10'],
            'The start date must be on or before the end date.',
        ];
    }
}
