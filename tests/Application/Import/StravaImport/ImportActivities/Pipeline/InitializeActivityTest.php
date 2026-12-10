<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\StravaImport\ImportActivities\Pipeline;

use App\Application\Import\StravaImport\ImportActivities\Pipeline\ActivityImportContext;
use App\Application\Import\StravaImport\ImportActivities\Pipeline\InitializeActivity;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Gear\GearRepository;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use PHPUnit\Framework\Attributes\DataProvider;

class InitializeActivityTest extends ContainerTestCase
{
    private InitializeActivity $initializeActivity;

    #[DataProvider('provideAthleteCounts')]
    public function testProcessReAppliesTheAthleteCountOfAnActivityWeAlreadyKnow(
        bool $wasGroupActivity,
        int $athleteCount,
        bool $expected,
    ): void {
        $activityId = ActivityId::fromUnprefixed('1');
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withIsGroupActivity($wasGroupActivity)
                ->build(),
            [],
        ));

        $rawStravaData = Json::decode(file_get_contents(__DIR__.'/../../../../../Domain/Activity/fixtures/raw-strava-activity.json') ?: '');
        $rawStravaData['athlete_count'] = $athleteCount;

        $context = $this->initializeActivity->process(ActivityImportContext::create(
            activityId: $activityId,
            rawStravaData: $rawStravaData,
            isNewActivity: false,
        ));

        $activity = $context->getActivity();
        $this->assertNotNull($activity);
        $this->assertEquals($expected, $activity->isGroupActivity());
    }

    public function testProcessKeepsTheGroupActivityFlagWhenStravaDoesNotReportAnAthleteCount(): void
    {
        $activityId = ActivityId::fromUnprefixed('1');
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withIsGroupActivity(true)
                ->build(),
            [],
        ));

        $rawStravaData = Json::decode(file_get_contents(__DIR__.'/../../../../../Domain/Activity/fixtures/raw-strava-activity.json') ?: '');
        unset($rawStravaData['athlete_count']);

        $context = $this->initializeActivity->process(ActivityImportContext::create(
            activityId: $activityId,
            rawStravaData: $rawStravaData,
            isNewActivity: false,
        ));

        $activity = $context->getActivity();
        $this->assertNotNull($activity);
        $this->assertTrue($activity->isGroupActivity());
    }

    public function testProcessReAppliesTheDescriptionOfAnActivityWeAlreadyKnow(): void
    {
        $activityId = ActivityId::fromUnprefixed('1');
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withDescription('Old description')
                ->build(),
            [],
        ));

        $rawStravaData = Json::decode(file_get_contents(__DIR__.'/../../../../../Domain/Activity/fixtures/raw-strava-activity.json') ?: '');
        $rawStravaData['description'] = 'Updated description';

        $context = $this->initializeActivity->process(ActivityImportContext::create(
            activityId: $activityId,
            rawStravaData: $rawStravaData,
            isNewActivity: false,
        ));

        $activity = $context->getActivity();
        $this->assertNotNull($activity);
        $this->assertEquals('Updated description', $activity->getDescription());
    }

    public function testProcessKeepsTheDescriptionWhenStravaDoesNotReportOne(): void
    {
        $activityId = ActivityId::fromUnprefixed('1');
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withDescription('Old description')
                ->build(),
            [],
        ));

        $rawStravaData = Json::decode(file_get_contents(__DIR__.'/../../../../../Domain/Activity/fixtures/raw-strava-activity.json') ?: '');
        unset($rawStravaData['description']);

        $context = $this->initializeActivity->process(ActivityImportContext::create(
            activityId: $activityId,
            rawStravaData: $rawStravaData,
            isNewActivity: false,
        ));

        $activity = $context->getActivity();
        $this->assertNotNull($activity);
        $this->assertEquals('Old description', $activity->getDescription());
    }

    public static function provideAthleteCounts(): \Generator
    {
        yield 'other athletes joined after the first import' => [false, 5, true];
        yield 'the other athletes are gone' => [true, 1, false];
        yield 'still a group activity' => [true, 3, true];
        yield 'still a solo activity' => [false, 1, false];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->initializeActivity = new InitializeActivity(
            $this->getContainer()->get(ActivityRepository::class),
            $this->getContainer()->get(GearRepository::class),
        );
    }
}
