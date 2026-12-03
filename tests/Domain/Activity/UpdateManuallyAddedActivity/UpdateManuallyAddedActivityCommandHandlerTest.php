<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\UpdateManuallyAddedActivity;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\UpdateManuallyAddedActivity\UpdateManuallyAddedActivity;
use App\Domain\Activity\UpdateManuallyAddedActivity\UpdateManuallyAddedActivityCommandHandler;
use App\Domain\Activity\WorkoutType;
use App\Domain\Activity\WorldType;
use App\Domain\Gear\GearId;
use App\Domain\Import\ImportMode;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemIds;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Domain\Media\MediaItems;
use App\Domain\Media\MediaItemStorage;
use App\Domain\Settings\DbalSettingsRepository;
use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use League\Flysystem\FilesystemOperator;

class UpdateManuallyAddedActivityCommandHandlerTest extends ContainerTestCase
{
    private CommandBus $commandBus;
    private ActivityRepository $activityRepository;
    private FilesystemOperator $fileStorage;

    public function testHandle(): void
    {
        $this->addManuallyAddedActivity();

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'description' => 'A nice run',
            'sportType' => 'Run',
            'workoutType' => 'race',
            'startDateTime' => '2023-10-18T07:30',
            'duration' => ['hours' => 0, 'minutes' => 50, 'seconds' => 0],
            'distance' => '10',
            'elevation' => '120',
            'calories' => '750',
            'averageHeartRate' => '140',
            'maxHeartRate' => '172',
            'gearId' => 'gear-1',
            'isCommute' => 'true',
            'isGroupActivity' => 'true',
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertSame('My updated manual activity', $activity->getOriginalName());
        $this->assertSame('A nice run', $activity->getDescription());
        $this->assertSame(SportType::RUN, $activity->getSportType());
        $this->assertSame(WorkoutType::RACE, $activity->getWorkoutType());
        $this->assertSame(ImportSource::MANUAL, $activity->getImportSource());
        $this->assertSame(WorldType::REAL_WORLD, $activity->getWorldType());
        $this->assertEquals(SerializableDateTime::fromString('2023-10-18 07:30:00'), $activity->getStartDate());
        $this->assertSame(10.0, $activity->getDistance()->toFloat());
        $this->assertSame(120.0, $activity->getElevation()->toFloat());
        $this->assertSame(3000, $activity->getMovingTimeInSeconds());
        $this->assertSame(3000, $activity->getElapsedTimeInSeconds());
        $this->assertSame(12.0, $activity->getAverageSpeed()->toFloat());
        $this->assertSame(12.0, $activity->getMaxSpeed()->toFloat());
        $this->assertEquals(GearId::fromUnprefixed('1'), $activity->getGearId());
        $this->assertSame(750, $activity->getCalories());
        $this->assertSame(140, $activity->getAverageHeartRate());
        $this->assertSame(172, $activity->getMaxHeartRate());
        $this->assertNull($activity->getDeviceName());
        $this->assertTrue($activity->isCommute());
        $this->assertTrue($activity->isGroupActivity());
    }

    public function testHandleClearsOptionalFields(): void
    {
        $this->addManuallyAddedActivity();

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Workout',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertSame('', $activity->getDescription());
        $this->assertNull($activity->getDeviceName());
        $this->assertNull($activity->getGearId());
        $this->assertNull($activity->getWorkoutType());
        $this->assertNull($activity->getCalories());
        $this->assertNull($activity->getAverageHeartRate());
        $this->assertNull($activity->getMaxHeartRate());
        $this->assertFalse($activity->isCommute());
        $this->assertFalse($activity->isGroupActivity());
        $this->assertSame(0.0, $activity->getDistance()->toFloat());
        $this->assertSame(0.0, $activity->getAverageSpeed()->toFloat());
    }

    public function testHandleConvertsImperialInput(): void
    {
        $this->provideAppearanceSettingsWithUnitSystem('imperial');
        $this->addManuallyAddedActivity();

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['hours' => 1],
            'distance' => '10',
            'elevation' => '100',
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertSame(16.093, round($activity->getDistance()->toFloat(), 3));
        $this->assertSame(30.0, round($activity->getElevation()->toFloat(), 1));
        $this->assertSame(16.093, round($activity->getAverageSpeed()->toFloat(), 3));
    }

    public function testHandleKeepsTheActivityInTheRealWorld(): void
    {
        $this->addManuallyAddedActivity();

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            // A virtual platform in the name does not make this a virtual activity.
            'name' => 'My MyWhoosh ride',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertSame(WorldType::REAL_WORLD, $activity->getWorldType());
    }

    public function testHandleAddsNewAndRemovesImagesWhileKeepingTheRest(): void
    {
        $this->fileStorage->write('activities/keep.png', 'keep');
        $this->fileStorage->write('activities/drop.png', 'drop');
        $this->getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('drop'))
            ->withPath(MediaItemPath::fromString('activities/drop.png'))
            ->build());
        $this->addManuallyAddedActivity(MediaItemId::fromUnprefixed('keep'), MediaItemId::fromUnprefixed('drop'));

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
            'mediaItems' => Json::encode([
                ['status' => 'removed', 'id' => 'mediaItem-drop'],
                ['status' => 'new', 'filename' => 'new.jpg', 'content' => base64_encode('new-content')],
            ]),
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertEquals(
            MediaItemIds::fromArray([MediaItemId::fromUnprefixed('keep'), MediaItemId::fromUnprefixed('0025176c-5652-11ee-923d-02424dd627d5')]),
            $activity->getMediaItemIds(),
        );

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

    public function testHandleLeavesImagesUntouchedWhenNothingChanged(): void
    {
        $this->fileStorage->write('activities/existing.png', 'binary');
        $this->addManuallyAddedActivity(MediaItemId::fromUnprefixed('existing'));

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
            'mediaItems' => '[]',
        ])));

        $activity = $this->activityRepository->find(ActivityId::fromUnprefixed('1'));

        $this->assertEquals(MediaItemIds::fromArray([MediaItemId::fromUnprefixed('existing')]), $activity->getMediaItemIds());
        $this->assertTrue($this->fileStorage->fileExists('activities/existing.png'));
    }

    public function testHandleThrowsWhenTheActivityWasNotAddedManually(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withImportSource(ImportSource::FIT_FILE)
                ->build(),
            rawData: [],
        ));

        $this->expectExceptionObject(CouldNotProcessCommand::withReason('Only manually added activities can be updated this way.'));

        $this->commandBus->dispatch(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
        ])));
    }

    public function testHandleThrowsWhenNotRunningInFileImportMode(): void
    {
        $this->addManuallyAddedActivity();

        $handler = new UpdateManuallyAddedActivityCommandHandler(
            activityRepository: $this->activityRepository,
            settingsRepository: $this->getContainer()->get(SettingsRepository::class),
            mediaItemStorage: $this->getContainer()->get(MediaItemStorage::class),
            importMode: ImportMode::STRAVA_API,
        );

        $this->expectExceptionObject(CouldNotProcessCommand::withReason('Manually added activities can only be updated when running in file import mode.'));

        $handler->handle(UpdateManuallyAddedActivity::fromPayload(Input::from([
            'activityId' => 'activity-1',
            'name' => 'My updated manual activity',
            'sportType' => 'Run',
            'startDateTime' => '2023-10-17T16:15',
            'duration' => ['minutes' => 30],
        ])));
    }

    private function addManuallyAddedActivity(MediaItemId ...$mediaItemIds): void
    {
        $activity = ActivityBuilder::fromDefaults()
            ->withActivityId(ActivityId::fromUnprefixed('1'))
            ->withImportSource(ImportSource::MANUAL)
            ->withName('My manual activity')
            ->withSportType(SportType::RIDE)
            ->withStartDateTime(SerializableDateTime::fromString('2023-10-17 16:15:00'))
            // A device name can only linger from before manual activities dropped the field.
            ->withDeviceName('Garmin Edge')
            ->withMovingTimeInSeconds(3000)
            ->withAverageHeartRate(130)
            ->withMaxHeartRate(160)
            ->withDistance(Kilometer::from(10))
            ->withElevation(Meter::from(120))
            ->withMediaItemIds(...$mediaItemIds)
            ->build();

        $this->activityRepository->add(ActivityWithRawData::fromState(
            activity: $activity,
            rawData: [],
        ));
    }

    private function provideAppearanceSettingsWithUnitSystem(string $unitSystem): void
    {
        /** @var DbalSettingsRepository $settingsRepository */
        $settingsRepository = $this->getContainer()->get(DbalSettingsRepository::class);
        $settingsRepository->saveGroup(SettingsGroup::APPEARANCE, [
            'locale' => 'en_US',
            'unitSystem' => $unitSystem,
            'timeFormat' => 24,
            'dateFormat' => ['short' => 'd-m-y', 'normal' => 'd-m-Y'],
        ]);
    }

    #[\Override]
    protected function importMode(): ImportMode
    {
        return ImportMode::FILES;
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
