<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\UpdateActivity;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\UpdateActivity\UpdateActivity;
use App\Domain\Activity\WorkoutType;
use App\Domain\Gear\GearId;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Domain\Media\MediaItems;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\Serialization\Input;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use League\Flysystem\FilesystemOperator;

class UpdateActivityCommandHandlerTest extends ContainerTestCase
{
    private CommandBus $commandBus;
    private ActivityRepository $activityRepository;
    private FilesystemOperator $fileStorage;

    public function testHandle(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Original activity')
                ->withSportType(SportType::RIDE)
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Run',
            'workoutType' => 'race',
            'description' => 'Updated description',
            'deviceName' => 'Garmin Edge',
            'gearId' => 'gear-1',
            'calories' => '500',
            'isCommute' => 'true',
            'isGroupActivity' => 'true',
            'excludedFrom' => ['peakPowerOutputs' => 'true', 'bestEfforts' => 'true'],
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertSame('Updated activity', $activity->getOriginalName());
        $this->assertSame(SportType::RUN, $activity->getSportType());
        $this->assertSame(WorkoutType::RACE, $activity->getWorkoutType());
        $this->assertSame('Updated description', $activity->getDescription());
        $this->assertSame('Garmin Edge', $activity->getDeviceName());
        $this->assertEquals(GearId::fromUnprefixed('1'), $activity->getGearId());
        $this->assertSame(500, $activity->getCalories());
        $this->assertTrue($activity->isCommute());
        $this->assertTrue($activity->isGroupActivity());
        $this->assertEquals(
            ActivityExclusions::fromArray([ActivityExclusion::PEAK_POWER_OUTPUTS, ActivityExclusion::BEST_EFFORTS]),
            $activity->getExcludedFrom(),
        );
    }

    public function testHandleRemovesTheExclusionFromPeakPowerOutputs(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withExcludedFrom(ActivityExclusion::PEAK_POWER_OUTPUTS, ActivityExclusion::BEST_EFFORTS)
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'excludedFrom' => ['peakPowerOutputs' => 'false', 'bestEfforts' => 'true'],
        ])));

        $this->assertEquals(
            ActivityExclusions::fromArray([ActivityExclusion::BEST_EFFORTS]),
            $this->activityRepository->find(ActivityId::fromUnprefixed('1'))->getExcludedFrom(),
        );
    }

    public function testHandleClearsCalories(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withCalories(500)
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'calories' => '',
        ])));

        $this->assertNull($this->activityRepository->find(ActivityId::fromUnprefixed('1'))->getCalories());
    }

    public function testHandleLeavesImagesUntouchedWhenImagesKeyIsMissing(): void
    {
        $this->fileStorage->write('activities/existing.png', 'binary');
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withMediaItemIds(MediaItemId::fromUnprefixed('existing'))
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertEquals(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('existing')]), $activity->getMediaItemIds());
        $this->assertTrue($this->fileStorage->fileExists('activities/existing.png'));
    }

    public function testHandleRemovesImages(): void
    {
        $this->fileStorage->write('activities/existing.png', 'binary');
        $mediaItemRepository = $this->getContainer()->get(MediaItemRepository::class);
        $mediaItemRepository->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('existing'))
            ->withPath(MediaItemPath::fromString('activities/existing.png'))
            ->build());
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withMediaItemIds(MediaItemId::fromUnprefixed('existing'))
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'mediaItems' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-existing'],
            ]),
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertTrue($activity->getMediaItemIds()->isEmpty());
        $this->assertFalse($this->fileStorage->fileExists('activities/existing.png'));
        $this->assertTrue($mediaItemRepository->findByIds(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('existing')]))->isEmpty());
    }

    public function testHandleLeavesImagesUntouchedWhenNothingChanged(): void
    {
        $this->fileStorage->write('activities/existing.png', 'binary');
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withMediaItemIds(MediaItemId::fromUnprefixed('existing'))
                ->build(),
            rawData: [],
        ));

        // Unchanged images are not part of the payload, an empty list means nothing was added or removed.
        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'mediaItems' => '[]',
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertEquals(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('existing')]), $activity->getMediaItemIds());
        $this->assertTrue($this->fileStorage->fileExists('activities/existing.png'));
    }

    public function testHandleAddsNewAndRemovesImagesWhileKeepingTheRest(): void
    {
        $this->fileStorage->write('activities/keep.png', 'keep');
        $this->fileStorage->write('activities/drop.png', 'drop');
        $this->getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('drop'))
            ->withPath(MediaItemPath::fromString('activities/drop.png'))
            ->build());
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withMediaItemIds(MediaItemId::fromUnprefixed('keep'), MediaItemId::fromUnprefixed('drop'))
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'mediaItems' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-drop'],
                ['status' => 'new', 'filename' => 'new.jpg', 'content' => base64_encode('new-content')],
            ]),
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertEquals(
            MediaItemIds::fromArray([MediaItemId::fromUnprefixed('keep'), MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5')]),
            $activity->getMediaItemIds(),
        );

        // The dropped image was deleted, the kept one is untouched and the new one was written.
        $this->assertFalse($this->fileStorage->fileExists('activities/drop.png'));
        $this->assertTrue($this->fileStorage->fileExists('activities/keep.png'));
        $this->assertSame('new-content', $this->fileStorage->read('activities/0025176c-5652-11ee-923d-02424dd627d5.jpg'));
        $this->assertEquals(
            MediaItems::fromArray([
                MediaItemBuilder::fromDefaults()
                    ->withMediaItemId(MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'))
                    ->withPath(MediaItemPath::fromString('activities/0025176c-5652-11ee-923d-02424dd627d5.jpg'))
                    ->build(),
            ]),
            $this->getContainer()->get(MediaItemRepository::class)->findByIds(MediaItemIds::fromArray([
                MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5'),
                MediaItemId::fromUnprefixed('drop'),
            ])),
        );
    }

    public function testHandleDoesNotDeleteFilesThatDoNotBelongToTheActivity(): void
    {
        $this->fileStorage->write('activities/someone-else.png', 'binary');
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->build(),
            rawData: [],
        ));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'Updated activity',
            'sportType' => 'Ride',
            'mediaItems' => json_encode([
                ['status' => 'removed', 'id' => 'mediaItem-someone-else'],
            ]),
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));
        $this->assertTrue($activity->getMediaItemIds()->isEmpty());
        // A removed path that was never attached to this activity may not delete the file from disk.
        $this->assertTrue($this->fileStorage->fileExists('activities/someone-else.png'));
    }

    public function testHandleThrowsWhenActivityNotFound(): void
    {
        $this->expectExceptionObject(new EntityNotFound('Activity "activity-999" not found'));

        $this->commandBus->dispatch(UpdateActivity::fromPayload(Input::from([
            'activityId' => 'activity-999',
            'name' => 'Updated activity',
            'sportType' => 'Run',
        ])));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->commandBus = $this->getContainer()->get(CommandBus::class);
        $this->activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $this->fileStorage = $this->getContainer()->get('file.storage');
    }
}
