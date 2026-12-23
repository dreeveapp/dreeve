<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Collection\AddActivityCollection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\Collection\AddActivityCollection\AddActivityCollection;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Media\MediaItemBuilder;

class AddActivityCollectionCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $this->getContainer()->get(CommandBus::class)->dispatch(AddActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => '  Mallorca  ',
            'type' => 'race',
            'raceDistance' => '26.2',
            'raceDistanceUnit' => 'mi',
            'description' => '  Spring cycling week  ',
            'activityIds' => ['activity-1', 'Morning ride (activity-2)'],
            'useRouteMapAsCover' => 'true',
            'coverMediaItem' => json_encode([
                ['status' => 'new', 'filename' => 'cover.jpg', 'content' => base64_encode('image-content')],
            ]),
        ])));

        $activityCollection = $this->getContainer()->get(ActivityCollectionRepository::class)->find(ActivityCollectionId::fromUnprefixed('1'));
        $this->assertSame('Mallorca', $activityCollection->getName());
        $this->assertSame('Spring cycling week', $activityCollection->getDescription());
        $this->assertSame(ActivityCollectionType::RACE, $activityCollection->getType());
        $this->assertEquals(Mile::from(26.2), $activityCollection->getRaceDistance());
        $this->assertEquals(ActivityIds::fromArray([ActivityId::fromUnprefixed('1'), ActivityId::fromUnprefixed('2')]), $activityCollection->getActivityIds());
        $this->assertEquals(SerializableDateTime::fromString('2023-10-17 16:15:04'), $activityCollection->getCreatedOn());
        $this->assertEquals(MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'), $activityCollection->getCoverMediaItemId());
        $this->assertTrue($activityCollection->useRouteMapAsCover());
        $this->assertSame('image-content', $this->getContainer()->get('file.storage')->read('activity-collections/0025176c-5652-11ee-923d-02424dd627d5.jpg'));
        $this->assertEquals(
            MediaItemBuilder::fromDefaults()
                ->withMediaItemId(MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'))
                ->withPath(MediaItemPath::fromString('activity-collections/0025176c-5652-11ee-923d-02424dd627d5.jpg'))
                ->build(),
            $this->getContainer()->get(MediaItemRepository::class)->find(MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5')),
        );
    }

    public function testHandleWithoutDescription(): void
    {
        $this->getContainer()->get(CommandBus::class)->dispatch(AddActivityCollection::fromPayload(Input::from([
            'activityCollectionId' => 'activityCollection-1',
            'name' => 'Mallorca',
            'type' => 'event',
            'description' => '   ',
            'raceDistance' => 'ignored',
        ])));

        $activityCollection = $this->getContainer()->get(ActivityCollectionRepository::class)->find(ActivityCollectionId::fromUnprefixed('1'));
        $this->assertNull($activityCollection->getDescription());
        $this->assertNull($activityCollection->getCoverMediaItemId());
        $this->assertNull($activityCollection->getRaceDistance());
        $this->assertSame(ActivityCollectionType::EVENT, $activityCollection->getType());
        $this->assertEquals(ActivityIds::empty(), $activityCollection->getActivityIds());
        $this->assertFalse($activityCollection->useRouteMapAsCover());
    }
}
