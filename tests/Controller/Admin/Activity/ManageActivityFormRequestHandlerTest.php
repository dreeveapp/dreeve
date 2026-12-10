<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Activity;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Domain\Gear\GearId;
use App\Domain\Gear\GearRepository;
use App\Domain\Gear\GearType;
use App\Domain\Import\ImportMode;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Twig\SvgsTwigExtension;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Gear\GearBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class ManageActivityFormRequestHandlerTest extends AdminWebTestCase
{
    public function testRendersTheAddFormInFilesMode(): void
    {
        $this->withImportMode(ImportMode::FILES);

        static::getContainer()->get(SettingsRepository::class)->saveGroup(SettingsGroup::APPEARANCE, [
            'sportTypesSortingOrder' => [SportType::WALK->value, SportType::RUN->value],
        ]);

        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withGearType(GearType::CUSTOM)
                ->withName('My Custom Gear')
                ->build()
        );
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('zwift-bike'))
                ->withGearType(GearType::CUSTOM)
                ->withName('Zwift bike')
                ->build()
        );
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('old-shoes'))
                ->withGearType(GearType::CUSTOM)
                ->withName('Old shoes')
                ->withIsRetired(true)
                ->build()
        );
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('zwift-ride'))
                ->withDistance(Kilometer::from(40))
                ->withGearId(GearId::fromUnprefixed('zwift-bike'))
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/add');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Add activity', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="manually-create-activity"]');
        $this->assertCount(1, $form);

        // Nothing is prefilled and no Strava-sourced field is disabled.
        $this->assertCount(0, $crawler->filter('input[name="activityId"]'));
        $this->assertSame('', (string) $crawler->filter('input#activity-name')->attr('value'));
        $this->assertNull($crawler->filter('input#activity-name')->attr('disabled'));

        // The fields that only exist on the manual form.
        $this->assertCount(1, $form->filter('input[name="startDateTime"][type="datetime-local"]'));
        $this->assertCount(1, $form->filter('input[name="distance"]'));
        $this->assertCount(1, $form->filter('input[name="elevation"]'));
        $this->assertCount(1, $form->filter('input[name="calories"]'));
        $this->assertCount(1, $form->filter('input[name="averageHeartRate"]'));
        $this->assertCount(1, $form->filter('input[name="maxHeartRate"]'));
        $this->assertCount(1, $form->filter('input[name="duration[hours]"]'));
        $this->assertCount(1, $form->filter('input[name="duration[minutes]"]'));
        $this->assertCount(1, $form->filter('input[name="duration[seconds]"]'));

        $this->assertSame(
            ['None', 'Race', 'Workout', 'Long run'],
            $crawler->filter('select#activity-workout-type option')->each(fn (Crawler $option): string => $option->text()),
        );

        $sportTypeOptions = $crawler->filter('select#activity-sport-type option')->each(fn (Crawler $option): ?string => $option->attr('value'));
        $this->assertCount(count(SportType::cases()), $sportTypeOptions);
        $this->assertSame(
            [SportType::WALK->value, SportType::HIKE->value, SportType::RUN->value],
            array_slice($sportTypeOptions, 0, 3),
        );

        // Distance and elevation are entered in the configured unit system.
        $this->assertStringContainsString('(km)', $crawler->filter('label[for="activity-distance"]')->text());
        $this->assertStringContainsString('(m)', $crawler->filter('label[for="activity-elevation"]')->text());

        $this->assertSame(
            [
                ['Cycling' => ['Zwift bike']],
                ['Unused gear' => ['My Custom Gear']],
                ['Retired' => ['Old shoes ☠️']],
            ],
            $crawler->filter('select#activity-gear optgroup')->each(fn (Crawler $optgroup): array => [
                (string) $optgroup->attr('label') => $optgroup->filter('option')->each(fn (Crawler $option): string => $option->text()),
            ]),
        );

        // Images can be attached right away.
        $this->assertCount(1, $crawler->filter('[data-image-dropzone]'));

        $this->assertCount(0, $crawler->filter('a.btn--danger'));
    }

    public function testRendersTheManuallyAddedActivityFormPrefilledOnEdit(): void
    {
        $this->withImportMode(ImportMode::FILES);

        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withGearType(GearType::CUSTOM)
                ->withName('My Custom Gear')
                ->build()
        );

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withImportSource(ImportSource::MANUAL)
                ->withName('My manual activity')
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::RACE)
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-17 16:15:00'))
                ->withMovingTimeInSeconds(3723)
                ->withDistance(Kilometer::from(10.5))
                ->withElevation(Meter::from(120))
                ->withCalories(750)
                ->withAverageHeartRate(140)
                ->withMaxHeartRate(172)
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withIsCommute(true)
                ->withIsGroupActivity(true)
                ->withMediaItemIds(
                    MediaItemId::fromUnprefixed('image'),
                    MediaItemId::fromUnprefixed('image-with-metadata'),
                )
                ->build(),
            [],
        ));

        static::getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('image'))
            ->withPath(MediaItemPath::fromString('activities/image.jpg'))
            ->build());
        static::getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('image-with-metadata'))
            ->withPath(MediaItemPath::fromString('activities/image-with-metadata.jpg'))
            ->withCoordinate(Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString('51.2'),
                longitude: Longitude::fromString('3.2'),
            ))
            ->withTakenOn(SerializableDateTime::fromString('2023-10-17 16:30:00'))
            ->build());

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Edit activity', $crawler->filter('h3')->text());

        // Manually added activities are updated through the form they were added with.
        $form = $crawler->filter('form[data-dispatch-command="update-manually-added-activity"]');
        $this->assertCount(1, $form);

        $this->assertSame((string) ActivityId::fromUnprefixed('1'), $form->filter('input[name="activityId"]')->attr('value'));
        $this->assertSame('My manual activity', $form->filter('input[name="name"]')->attr('value'));
        $this->assertNotNull($form->filter('select#activity-sport-type option[value="Run"]')->attr('selected'));
        $this->assertNotNull($form->filter('select#activity-workout-type option[value="race"]')->attr('selected'));
        $this->assertSame('2023-10-17T16:15', $form->filter('input[name="startDateTime"]')->attr('value'));

        // 3723 seconds, split over the three duration inputs.
        $this->assertSame('1', $form->filter('input[name="duration[hours]"]')->attr('value'));
        $this->assertSame('2', $form->filter('input[name="duration[minutes]"]')->attr('value'));
        $this->assertSame('3', $form->filter('input[name="duration[seconds]"]')->attr('value'));

        // Distance and elevation are rendered in the configured unit system.
        $this->assertSame('10.5', $form->filter('input[name="distance"]')->attr('value'));
        $this->assertSame('120', $form->filter('input[name="elevation"]')->attr('value'));
        $this->assertSame('750', $form->filter('input[name="calories"]')->attr('value'));
        $this->assertSame('140', $form->filter('input[name="averageHeartRate"]')->attr('value'));
        $this->assertSame('172', $form->filter('input[name="maxHeartRate"]')->attr('value'));

        $this->assertNotNull($form->filter('select#activity-gear option[value="gear-custom-gear"]')->attr('selected'));
        $this->assertNotNull($form->filter('input#activity-is-commute')->attr('checked'));
        $this->assertNotNull($form->filter('input#activity-is-group-activity')->attr('checked'));

        // A manually added activity was never recorded, so there is no device to pick.
        $this->assertCount(0, $form->filter('select#activity-device-name'));

        // Nothing is locked down, manually added activities own all their data.
        $this->assertNull($crawler->filter('input#activity-name')->attr('disabled'));
        $this->assertNull($crawler->filter('select#activity-sport-type')->attr('disabled'));

        // The existing image can be managed.
        $this->assertCount(1, $crawler->filter('[data-image-dropzone]'));
        $svgs = static::getContainer()->get(SvgsTwigExtension::class);
        $calendarIcon = $svgs->svg(
            name: 'calendar',
            size: 'size-3',
            iconColor: 'shrink-0',
        );
        $globeIcon = $svgs->svg(
            name: 'globe',
            size: 'size-3',
            iconColor: 'shrink-0',
        );
        $this->assertSame(
            [
                [
                    'url' => '/files/activities/image.jpg',
                    'name' => 'image.jpg',
                    'id' => 'mediaItem-image',
                    'editUrl' => '/admin/activities/activity-1/media/mediaItem-image/edit?redirectTo=%2Fadmin%2Factivities%2Factivity-1%2Fedit',
                    'metadata' => [
                        ['icon' => $calendarIcon, 'label' => 'No date', 'missing' => true],
                        ['icon' => $globeIcon, 'label' => 'No location', 'missing' => true],
                    ],
                ],
                [
                    'url' => '/files/activities/image-with-metadata.jpg',
                    'name' => 'image-with-metadata.jpg',
                    'id' => 'mediaItem-image-with-metadata',
                    'editUrl' => '/admin/activities/activity-1/media/mediaItem-image-with-metadata/edit?redirectTo=%2Fadmin%2Factivities%2Factivity-1%2Fedit',
                    'metadata' => [
                        ['icon' => $calendarIcon, 'label' => '17-10-2023', 'missing' => false],
                        ['icon' => $globeIcon, 'label' => 'Location set', 'missing' => false],
                    ],
                ],
            ],
            Json::decode((string) $crawler->filter('[data-image-dropzone]')->attr('data-existing-images')),
        );

        $this->assertSame(
            '/admin/activities/activity-1/delete',
            $crawler->filter('a.btn--danger')->attr('href'),
        );
    }

    public function testAddFormIsNotAvailableInStravaApiMode(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/activities/add');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testRendersTheEditFormPrefilledWithTheActivity(): void
    {
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Morning Run')
                ->withWorkoutType(WorkoutType::RACE)
                ->withGearId(GearId::fromUnprefixed('5'))
                ->withDeviceName('Garmin Edge')
                ->withCalories(500)
                ->withIsCommute(true)
                ->withIsGroupActivity(true)
                ->withMediaItemIds(MediaItemId::fromUnprefixed('image'))
                ->withExcludedFrom(ActivityExclusion::PEAK_POWER_OUTPUTS)
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Edit activity', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="update-activity"]');
        $this->assertCount(1, $form);

        $this->assertSame((string) ActivityId::fromUnprefixed('1'), $form->filter('input[name="activityId"]')->attr('value'));
        $this->assertSame('Morning Run', $form->filter('input[name="name"]')->attr('value'));

        // All Strava-sourced fields are disabled.
        $this->assertNotNull($crawler->filter('input#activity-name')->attr('disabled'));
        $this->assertNotNull($crawler->filter('select#activity-sport-type')->attr('disabled'));
        $this->assertNotNull($crawler->filter('select#activity-workout-type')->attr('disabled'));
        $this->assertNotNull($crawler->filter('select#activity-gear')->attr('disabled'));
        $this->assertNotNull($crawler->filter('select#activity-device-name')->attr('disabled'));
        $this->assertNotNull($crawler->filter('input#activity-calories')->attr('disabled'));
        $this->assertNotNull($crawler->filter('input#activity-is-commute')->attr('disabled'));
        $this->assertNotNull($crawler->filter('input#activity-is-group-activity')->attr('disabled'));

        // Disabled fields are not submitted, so their values are mirrored into hidden inputs.
        $this->assertSame('Morning Run', $crawler->filter('input[type="hidden"][name="name"]')->attr('value'));
        $this->assertCount(1, $crawler->filter('input[type="hidden"][name="sportType"]'));
        $this->assertSame('race', $crawler->filter('input[type="hidden"][name="workoutType"]')->attr('value'));
        $this->assertSame((string) GearId::fromUnprefixed('5'), $crawler->filter('input[type="hidden"][name="gearId"]')->attr('value'));
        $this->assertSame('Garmin Edge', $crawler->filter('input[type="hidden"][name="deviceName"]')->attr('value'));
        $this->assertSame('500', $crawler->filter('input[type="hidden"][name="calories"]')->attr('value'));
        // The commute checkbox can't submit while disabled, so its real value is preserved.
        $this->assertSame('true', $crawler->filter('input[type="hidden"][name="isCommute"]')->attr('value'));
        $this->assertSame('true', $crawler->filter('input[type="hidden"][name="isGroupActivity"]')->attr('value'));

        // Exclusions are local data, so they stay editable for Strava activities.
        $this->assertNull($crawler->filter('input[type="checkbox"][name="excludedFrom[peakPowerOutputs]"]')->attr('disabled'));
        $this->assertNotNull($crawler->filter('input[type="checkbox"][name="excludedFrom[peakPowerOutputs]"]')->attr('checked'));
        $this->assertNull($crawler->filter('input[type="checkbox"][name="excludedFrom[bestEfforts]"]')->attr('checked'));

        // The image upload is hidden entirely, since images can't be managed in Strava API mode.
        $this->assertCount(0, $crawler->filter('[data-image-dropzone]'));

        $this->assertCount(0, $crawler->filter('a.btn--danger'));

        $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('unknown').'/edit');
        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('provideRedirectToQueryParams')]
    public function testItHonoursASafeRedirectToOnEveryExit(string $redirectTo, string $expected): void
    {
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request(
            'GET',
            '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit?redirectTo='.urlencode($redirectTo)
        );

        $this->assertResponseIsSuccessful();

        $this->assertSame($expected, $crawler->filter('form[data-dispatch-command]')->attr('data-redirect'));
        $this->assertSame($expected, $crawler->filter('a[aria-label="Close"]')->attr('href'));
        $this->assertSame($expected, $crawler->filter('.btn--secondary')->attr('href'));
    }

    #[DataProvider('provideRedirectToQueryParams')]
    public function testDeleteHonoursASafeRedirectToOnEveryExit(string $redirectTo, string $expected): void
    {
        $this->withImportMode(ImportMode::FILES);

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->build(),
            [],
        ));
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        foreach ([
            '/admin/activities/'.ActivityId::fromUnprefixed('1').'/delete?redirectTo='.urlencode($redirectTo),
            '/admin/activities/delete?activityIds[]=activity-1&activityIds[]=activity-2&redirectTo='.urlencode($redirectTo),
        ] as $url) {
            $crawler = $this->client->request('GET', $url);

            $this->assertResponseIsSuccessful();

            $this->assertSame($expected, $crawler->filter('form[data-dispatch-command]')->attr('data-redirect'));
            $this->assertSame($expected, $crawler->filter('a[aria-label="Close"]')->attr('href'));
            $this->assertSame($expected, $crawler->filter('.btn--secondary')->attr('href'));
        }
    }

    public static function provideRedirectToQueryParams(): \Generator
    {
        yield 'a path within the app' => ['/activities/activity-1', '/activities/activity-1'];
        yield 'a filtered overview' => ['/admin/activities?filters%5BsportType%5D=Run&pagination%5Bpage%5D=2', '/admin/activities?filters%5BsportType%5D=Run&pagination%5Bpage%5D=2'];
        yield 'absolute url' => ['https://evil.com', '/admin/activities'];
    }

    public function testStravaApiModeAllowsAssigningCustomGear(): void
    {
        $gearRepository = static::getContainer()->get(GearRepository::class);
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('b1234'))
                ->withName('Other Strava Bike')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withGearType(GearType::CUSTOM)
                ->withName('My Custom Gear')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear-two'))
                ->withGearType(GearType::CUSTOM)
                ->withName('Second Custom Gear')
                ->build()
        );

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit');

        $this->assertResponseIsSuccessful();

        // No Strava gear is assigned, so the field is editable in Strava API mode.
        $this->assertNull($crawler->filter('select#activity-gear')->attr('disabled'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="gearId"]'));

        // Only custom gears are selectable, Strava gears would be reverted on the next import.
        $this->assertSame(
            ['None', 'My Custom Gear', 'Second Custom Gear'],
            $crawler->filter('select#activity-gear option')->each(fn (Crawler $option): string => $option->text()),
        );
        $this->assertNotNull($crawler->filter('select#activity-gear option[value="gear-custom-gear"]')->attr('selected'));
    }

    public function testStravaApiModeKeepsGearDisabledWhenStravaGearIsAssigned(): void
    {
        $gearRepository = static::getContainer()->get(GearRepository::class);
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('b5'))
                ->withName('Assigned Strava Bike')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withGearType(GearType::CUSTOM)
                ->withName('My Custom Gear')
                ->build()
        );

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withGearId(GearId::fromUnprefixed('b5'))
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit');

        $this->assertResponseIsSuccessful();

        // Even though custom gear exists, a gear assigned in Strava always wins on the
        // next import, so the field stays disabled.
        $this->assertNotNull($crawler->filter('select#activity-gear')->attr('disabled'));
        $this->assertSame((string) GearId::fromUnprefixed('b5'), $crawler->filter('input[type="hidden"][name="gearId"]')->attr('value'));
        $this->assertNotNull($crawler->filter('select#activity-gear option[value="gear-b5"]')->attr('selected'));
    }

    public function testFilesModeKeepsFieldsEditableAndShowsImages(): void
    {
        $this->withImportMode(ImportMode::FILES);

        $gearRepository = static::getContainer()->get(GearRepository::class);
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('b5'))
                ->withName('Strava Bike')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('custom-gear'))
                ->withGearType(GearType::CUSTOM)
                ->withName('My Custom Gear')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('trail-shoes'))
                ->withName('Trail shoes')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('road-shoes'))
                ->withName('Road shoes')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('walking-shoes'))
                ->withName('Walking shoes')
                ->build()
        );
        $gearRepository->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('old-bike'))
                ->withName('Old bike')
                ->withIsRetired(true)
                ->build()
        );

        foreach ([
            ['2', 'b5', SportType::RIDE],
            ['3', 'trail-shoes', SportType::RUN],
            ['4', 'trail-shoes', SportType::RUN],
            ['5', 'trail-shoes', SportType::RIDE],
            ['6', 'road-shoes', SportType::RUN],
            ['7', 'walking-shoes', SportType::WALK],
            ['8', 'old-bike', SportType::RIDE],
        ] as [$activityId, $gearId, $sportType]) {
            static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
                ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed($activityId))
                    ->withGearId(GearId::fromUnprefixed($gearId))
                    ->withSportType($sportType)
                    ->build(),
                [],
            ));
        }

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Morning Run')
                ->withWorkoutType(WorkoutType::RACE)
                ->withIsCommute(false)
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/edit');

        $this->assertResponseIsSuccessful();

        $this->assertNull($crawler->filter('input#activity-name')->attr('disabled'));
        $this->assertNull($crawler->filter('select#activity-sport-type')->attr('disabled'));
        $this->assertNull($crawler->filter('select#activity-workout-type')->attr('disabled'));
        $this->assertNull($crawler->filter('select#activity-gear')->attr('disabled'));
        $this->assertNull($crawler->filter('select#activity-device-name')->attr('disabled'));
        $this->assertNull($crawler->filter('input#activity-calories')->attr('disabled'));
        $this->assertNull($crawler->filter('input#activity-is-commute')->attr('disabled'));

        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="name"]'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="sportType"]'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="workoutType"]'));
        $this->assertSame(
            ['None', 'Race', 'Workout', 'Long run'],
            $crawler->filter('select#activity-workout-type option')->each(fn (Crawler $option): string => $option->text()),
        );
        $this->assertNotNull($crawler->filter('select#activity-workout-type option[value="race"]')->attr('selected'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="gearId"]'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="deviceName"]'));
        $this->assertCount(0, $crawler->filter('input[type="hidden"][name="calories"]'));
        $this->assertSame('false', $crawler->filter('input[type="hidden"][name="isCommute"]')->attr('value'));
        $this->assertNull($crawler->filter('input[type="checkbox"][name="excludedFrom[peakPowerOutputs]"]')->attr('checked'));

        // In files mode all gears are selectable, imported or custom. Gear used for rides is suggested first,
        // the rest is grouped per main activity type, and gear is never listed twice.
        $this->assertSame(
            [
                ['Suggested' => ['Strava Bike', 'Trail shoes']],
                ['Running' => ['Road shoes']],
                ['Walking' => ['Walking shoes']],
                ['Unused gear' => ['My Custom Gear']],
                ['Retired' => ['Old bike ☠️']],
            ],
            $crawler->filter('select#activity-gear optgroup')->each(fn (Crawler $optgroup): array => [
                (string) $optgroup->attr('label') => $optgroup->filter('option')->each(fn (Crawler $option): string => $option->text()),
            ]),
        );

        // The image upload is available.
        $this->assertCount(1, $crawler->filter('[data-image-dropzone]'));

        $this->assertSame(
            '/admin/activities/activity-1/delete',
            $crawler->filter('a.btn--danger')->attr('href'),
        );
    }

    public function testRendersTheDeleteConfirmationForTheActivity(): void
    {
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Morning Run')
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/'.ActivityId::fromUnprefixed('1').'/delete');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Delete activity', $crawler->filter('h3')->text());
        $this->assertStringContainsString('Morning Run', $crawler->filter('body')->text());

        $form = $crawler->filter('form[data-dispatch-command="delete-activities"]');
        $this->assertCount(1, $form);

        $this->assertSame((string) ActivityId::fromUnprefixed('1'), $form->filter('input[name="activityIds[]"]')->attr('value'));
        $this->assertCount(0, $crawler->filter('[data-activities-to-delete]'));
    }

    public function testRendersTheDeleteConfirmationForMultipleActivities(): void
    {
        $this->withImportMode(ImportMode::FILES);

        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withName('Morning Run')
                ->build(),
            [],
        ));
        static::getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withName('Evening <Walk>')
                ->build(),
            [],
        ));

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/activities/delete?activityIds[]=activity-1&activityIds[]=activity-2');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Delete activities', $crawler->filter('h3')->text());
        $this->assertStringContainsString('Are you sure you want to delete 2 activities?', $crawler->filter('body')->text());

        $form = $crawler->filter('form[data-dispatch-command="delete-activities"]');
        $this->assertCount(1, $form);
        $this->assertSame(
            ['activity-1', 'activity-2'],
            $form->filter('input[name="activityIds[]"]')->each(fn (Crawler $input): ?string => $input->attr('value')),
        );

        $listedActivities = $crawler->filter('[data-activities-to-delete] li');
        $this->assertCount(2, $listedActivities);
        $this->assertStringContainsString('Morning Run', $listedActivities->eq(0)->text());
        $this->assertStringContainsString('Evening <Walk>', $listedActivities->eq(1)->text());
    }

    public function testBulkDeleteIsNotAvailableInStravaApiMode(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/activities/delete?activityIds[]=activity-1');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testBulkDeleteRequiresAtLeastOneActivity(): void
    {
        $this->withImportMode(ImportMode::FILES);
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/activities/delete');

        $this->assertResponseStatusCodeSame(404);
    }
}
