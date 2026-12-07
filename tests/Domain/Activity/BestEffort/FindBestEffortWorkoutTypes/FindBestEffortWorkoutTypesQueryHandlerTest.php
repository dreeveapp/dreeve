<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes;

use App\Domain\Activity\ActivityExclusion;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\BestEffort\ActivityBestEffortRepository;
use App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes\FindBestEffortWorkoutTypes;
use App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes\FindBestEffortWorkoutTypesQueryHandler;
use App\Domain\Activity\BestEffort\FindBestEffortWorkoutTypes\FindBestEffortWorkoutTypesResponse;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Infrastructure\Measurement\Length\Meter;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\BestEffort\ActivityBestEffortBuilder;

class FindBestEffortWorkoutTypesQueryHandlerTest extends ContainerTestCase
{
    private FindBestEffortWorkoutTypesQueryHandler $queryHandler;
    private ActivityRepository $activityRepository;
    private ActivityBestEffortRepository $activityBestEffortRepository;

    public function testHandle(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('long-run'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::LONG_RUN)
                ->build(),
            []
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('race'))
                ->withSportType(SportType::RIDE)
                ->withWorkoutType(WorkoutType::RACE)
                ->build(),
            []
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('excluded-workout'))
                ->withSportType(SportType::RUN)
                ->withWorkoutType(WorkoutType::WORKOUT)
                ->withExcludedFrom(ActivityExclusion::BEST_EFFORTS)
                ->build(),
            []
        ));
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('no-workout-type'))
                ->withSportType(SportType::RUN)
                ->build(),
            []
        ));
        foreach ([
            'long-run' => SportType::RUN,
            'race' => SportType::RIDE,
            'excluded-workout' => SportType::RUN,
            'no-workout-type' => SportType::RUN,
        ] as $activityId => $sportType) {
            $this->activityBestEffortRepository->add(
                ActivityBestEffortBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed($activityId))
                    ->withSportType($sportType)
                    ->withDistanceInMeter(Meter::from(5000))
                    ->withTimeInSeconds(1200)
                    ->build()
            );
        }

        $response = $this->queryHandler->handle(new FindBestEffortWorkoutTypes());
        $this->assertInstanceOf(FindBestEffortWorkoutTypesResponse::class, $response);
        $this->assertSame(
            [WorkoutType::RACE, WorkoutType::LONG_RUN],
            $response->getWorkoutTypes()
        );

        $response = $this->queryHandler->handle(new FindBestEffortWorkoutTypes(ActivityType::RUN));
        $this->assertInstanceOf(FindBestEffortWorkoutTypesResponse::class, $response);
        $this->assertSame(
            [WorkoutType::LONG_RUN],
            $response->getWorkoutTypes()
        );
    }

    public function testHandleWithoutWorkoutTypes(): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withSportType(SportType::RUN)
                ->build(),
            []
        ));
        $this->activityBestEffortRepository->add(
            ActivityBestEffortBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withSportType(SportType::RUN)
                ->withDistanceInMeter(Meter::from(5000))
                ->withTimeInSeconds(1200)
                ->build()
        );

        $response = $this->queryHandler->handle(new FindBestEffortWorkoutTypes());
        $this->assertInstanceOf(FindBestEffortWorkoutTypesResponse::class, $response);
        $this->assertSame([], $response->getWorkoutTypes());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->queryHandler = new FindBestEffortWorkoutTypesQueryHandler($this->getConnection());
        $this->activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $this->activityBestEffortRepository = $this->getContainer()->get(ActivityBestEffortRepository::class);
    }
}
