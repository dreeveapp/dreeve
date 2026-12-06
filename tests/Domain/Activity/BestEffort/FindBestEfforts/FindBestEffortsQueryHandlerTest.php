<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\BestEffort\FindBestEfforts;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityExclusions;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\BestEffort\ActivityBestEffort;
use App\Domain\Activity\BestEffort\ActivityBestEffortRepository;
use App\Domain\Activity\BestEffort\FindBestEfforts\FindBestEfforts;
use App\Domain\Activity\BestEffort\FindBestEfforts\FindBestEffortsQueryHandler;
use App\Domain\Activity\BestEffort\FindBestEfforts\FindBestEffortsResponse;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\BestEffort\ActivityBestEffortBuilder;

class FindBestEffortsQueryHandlerTest extends ContainerTestCase
{
    private FindBestEffortsQueryHandler $queryHandler;
    private ActivityRepository $activityRepository;
    private ActivityBestEffortRepository $activityBestEffortRepository;

    public function testHandle(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-01 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1800)
                ->build()
        );
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(20000))
                ->withTimeInSeconds(3600)
                ->build()
        );
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-02 10:00:00'))
                ->withSportType(SportType::MOUNTAIN_BIKE_RIDE)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withSportType(SportType::MOUNTAIN_BIKE_RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1500)
                ->build()
        );
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('3'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-03 10:00:00'))
                ->withSportType(SportType::WALK)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('3'))
                ->withSportType(SportType::WALK)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(900)
                ->build()
        );

        $response = $this->queryHandler->handle(new FindBestEfforts());
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);

        $this->assertEquals(
            [
                ['activity-2', 1500],
                ['activity-1', 1800],
                ['activity-1', 3600],
            ],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): array => [
                (string) $bestEffort->getActivityId(),
                $bestEffort->getTimeInSeconds(),
            ])
        );

        $this->assertEquals(
            [
                'activity-2' => SerializableDateTime::fromString('2023-01-02 10:00:00'),
                'activity-1' => SerializableDateTime::fromString('2023-01-01 10:00:00'),
            ],
            $response->getStartDateTimePerActivity()
        );

        $response = $this->queryHandler->handle(new FindBestEfforts(ActivityType::RIDE, Kilometer::from(20)));
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);
        $this->assertEquals(
            [['activity-1', 3600]],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): array => [
                (string) $bestEffort->getActivityId(),
                $bestEffort->getTimeInSeconds(),
            ])
        );

        $response = $this->queryHandler->handle(new FindBestEfforts(ActivityType::RIDE, Kilometer::from(10)));
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);
        $this->assertEquals(
            ['activity-2', 'activity-1'],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): string => (string) $bestEffort->getActivityId())
        );

        $response = $this->queryHandler->handle(new FindBestEfforts(ActivityType::WALK, Kilometer::from(10)));
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);
        $this->assertTrue($response->getBestEfforts()->isEmpty());
    }

    public function testHandleFiltersByWorkoutType(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('race'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-01 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('race'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1200)
                ->build()
        );
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('workout'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-02 10:00:00'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::WORKOUT)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('workout'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1000)
                ->build()
        );

        $response = $this->queryHandler->handle(new FindBestEfforts(workoutType: WorkoutType::RACE));
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);
        $this->assertEquals(
            [['activity-race', 1200]],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): array => [
                (string) $bestEffort->getActivityId(),
                $bestEffort->getTimeInSeconds(),
            ])
        );

        $response = $this->queryHandler->handle(new FindBestEfforts());
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);
        $this->assertCount(2, $response->getBestEfforts());
    }

    public function testHandleWithEqualTimes(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-02 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1800)
                ->build()
        );
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-01 10:00:00'))
                ->withSportType(SportType::RIDE)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withSportType(SportType::RIDE)
                ->withDistanceInMeter(Meter::from(10000))
                ->withTimeInSeconds(1800)
                ->build()
        );

        $response = $this->queryHandler->handle(new FindBestEfforts());
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);

        $this->assertEquals(
            ['activity-2', 'activity-1'],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): string => (string) $bestEffort->getActivityId())
        );

        $this->activityRepository->update(ActivityWithRawData::fromState(
            $this->activityRepository->find(ActivityId::fromUnprefixed('2'))->withExcludedFrom(ActivityExclusions::fromArray([ActivityExclusion::BEST_EFFORTS])),
            []
        ));
        $response = $this->queryHandler->handle(new FindBestEfforts());
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);

        $this->assertEquals(
            ['activity-1'],
            $response->getBestEfforts()->map(fn (ActivityBestEffort $bestEffort): string => (string) $bestEffort->getActivityId())
        );
        $this->assertEquals(
            ['activity-1' => SerializableDateTime::fromString('2023-01-02 10:00:00')],
            $response->getStartDateTimePerActivity()
        );
    }

    public function testHandleWithoutBestEfforts(): void
    {
        $response = $this->queryHandler->handle(new FindBestEfforts());
        $this->assertInstanceOf(FindBestEffortsResponse::class, $response);

        $this->assertTrue($response->getBestEfforts()->isEmpty());
        $this->assertEquals([], $response->getStartDateTimePerActivity());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->queryHandler = new FindBestEffortsQueryHandler($this->getConnection());
        $this->activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $this->activityBestEffortRepository = $this->getContainer()->get(ActivityBestEffortRepository::class);
    }
}
