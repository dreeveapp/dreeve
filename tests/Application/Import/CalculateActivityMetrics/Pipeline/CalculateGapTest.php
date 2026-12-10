<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\CalculateActivityMetrics\Pipeline;

use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateGap;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Gap\GapSegment;
use App\Domain\Activity\Split\ActivitySplit;
use App\Domain\Activity\Split\ActivitySplitRepository;
use App\Domain\Activity\Split\ActivitySplits;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\ActivityStreamRepository;
use App\Domain\Activity\Stream\StreamType;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\Measurement\Velocity\SecPerKm;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Split\ActivitySplitBuilder;
use App\Tests\Domain\Activity\Stream\ActivityStreamBuilder;
use App\Tests\SpyOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

class CalculateGapTest extends ContainerTestCase
{
    private CalculateGap $calculateGap;
    private ActivitySplitRepository $activitySplitRepository;
    private ActivityStreamRepository $activityStreamRepository;
    private ActivityRepository $activityRepository;

    #[TestWith([SportType::RUN])]
    #[TestWith([SportType::TRAIL_RUN])]
    public function testProcessCalculatesGap(SportType $sportType): void
    {
        $activityId = ActivityId::fromUnprefixed('run-1');
        $this->addActivity($activityId, $sportType);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());
        $this->addMetricSplits($activityId, [1000.0, 1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNotNull($metricSplits->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($metricSplits->toArray()[1]->getGapPaceInSecondsPerKm());
        $this->assertStringContainsString('Calculated GAP for 1 activities', (string) $output);
    }

    public function testProcessSkipsActivitiesAlreadyWithGap(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-already-done');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());

        $existingGap = SecPerKm::from(999.0);
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000)
                ->withGapPace($existingGap)
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $gapPace = $metricSplits->toArray()[0]->getGapPaceInSecondsPerKm();
        $this->assertNotNull($gapPace);
        $this->assertEqualsWithDelta(
            999.0,
            $gapPace->toFloat(),
            0.01,
        );
    }

    public function testProcessSkipsNonRunActivity(): void
    {
        $activityId = ActivityId::fromUnprefixed('ride-1');
        $this->addActivity($activityId, SportType::RIDE);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());
        $this->addMetricSplits($activityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNull($metricSplits->toArray()[0]->getGapPaceInSecondsPerKm());
    }

    public function testProcessSkipsActivityWithMissingStreams(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-no-streams');
        $this->addActivity($activityId, SportType::RUN);
        $this->addMetricSplits($activityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNull($metricSplits->toArray()[0]->getGapPaceInSecondsPerKm());
    }

    public function testProcessSkipsActivityWithPartialStreams(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-partial');
        $this->addActivity($activityId, SportType::RUN);

        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::LAT_LNG)
                ->withData([[50.0, 4.0], [50.001, 4.001]])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::TIME)
                ->withData([0, 60])
                ->build()
        );
        // Missing ALTITUDE stream.

        $this->addMetricSplits($activityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNull($metricSplits->toArray()[0]->getGapPaceInSecondsPerKm());
    }

    /**
     * @param list<mixed> $latLng
     * @param list<float> $altitude
     * @param list<int>   $time
     * @param list<bool>  $moving
     */
    #[DataProvider('provideRawStreamsWithGap')]
    public function testProcessCalculatesGapFromRawStreams(array $latLng, array $altitude, array $time, array $moving): void
    {
        $activityId = ActivityId::fromUnprefixed('run-raw-streams');
        $this->addActivity($activityId, SportType::RUN);
        $this->addRawStreams(
            activityId: $activityId,
            latLng: $latLng,
            altitude: $altitude,
            time: $time,
            moving: $moving,
        );
        $this->addMetricSplitWithSpeed($activityId, 1000.0, 1000.0 / 10.0);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertStringContainsString('Calculated GAP for 1 activities', (string) $output);
    }

    /**
     * @return iterable<string, array{list<mixed>, list<float>, list<int>, list<bool>}>
     */
    public static function provideRawStreamsWithGap(): iterable
    {
        yield 'malformed coordinate items are skipped' => [['invalid', [50.0], [50.0, 4.0], [50.009, 4.0]], [100.0, 100.0, 100.0, 100.0], [0, 5, 10, 20], []];
        yield 'the shortest stream length is used' => [[[50.0, 4.0], [50.009, 4.0], [50.018, 4.0]], [100.0, 100.0], [0, 10], []];
        yield 'moving stream keeps the last two points' => [[[50.0, 4.0], [50.009, 4.0], [50.018, 4.0]], [100.0, 100.0, 100.0], [0, 10, 20], [false, true, true]];
        yield 'moving stream keeps all points' => [[[50.0, 4.0], [50.009, 4.0]], [100.0, 100.0], [0, 10], [true, true]];
    }

    /**
     * @param list<mixed> $latLng
     * @param list<float> $altitude
     * @param list<int>   $time
     * @param list<bool>  $moving
     */
    #[DataProvider('provideRawStreamsWithoutGap')]
    public function testProcessSkipsGapForUnusableRawStreams(array $latLng, array $altitude, array $time, array $moving): void
    {
        $activityId = ActivityId::fromUnprefixed('run-raw-streams');
        $this->addActivity($activityId, SportType::RUN);
        $this->addRawStreams(
            activityId: $activityId,
            latLng: $latLng,
            altitude: $altitude,
            time: $time,
            moving: $moving,
        );
        $this->addMetricSplitWithSpeed($activityId, 1000.0, 1000.0 / 10.0);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNull($split->getGapPaceInSecondsPerKm());
        $this->assertSame('', (string) $output);
    }

    /**
     * @return iterable<string, array{list<mixed>, list<float>, list<int>, list<bool>}>
     */
    public static function provideRawStreamsWithoutGap(): iterable
    {
        yield 'missing moving entries count as not moving' => [[[50.0, 4.0], [50.009, 4.0], [50.018, 4.0]], [100.0, 100.0, 100.0], [0, 10, 20], [true]];
        yield 'all coordinates malformed' => [['invalid', [50.0], [50.0, 4.0, 1.0]], [100.0, 100.0, 100.0], [0, 10, 20], []];
        yield 'moving stream filters out all points' => [[[50.0, 4.0], [50.009, 4.0], [50.018, 4.0]], [100.0, 100.0, 100.0], [0, 10, 20], [false, false, false]];
        yield 'shortest stream leaves fewer than two points' => [[[50.0, 4.0], [50.009, 4.0], [50.018, 4.0]], [100.0], [0, 10, 20], []];
        yield 'no segments are generated' => [[[50.0, 4.0], [50.0, 4.0], [50.009, 4.0]], [100.0, 100.0, 100.0], [0, 10, 10], []];
    }

    public function testProcessUpdatesImperialSplitsWhenMetricSplitsAreMissing(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-imperial-only');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildFlatTrackPoints());
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::IMPERIAL)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1609.34)
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $imperialSplit = $this->activitySplitRepository->findBy($activityId, UnitSystem::IMPERIAL)->toArray()[0];
        $this->assertNotNull($imperialSplit->getGapPaceInSecondsPerKm());
        $this->assertSame([], $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray());
    }

    public function testProcessUpdatesMetricAndImperialSplits(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-both-units');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());
        $this->addMetricSplits($activityId, [1000.0]);

        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::IMPERIAL)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1609.34)
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $metricSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $imperialSplits = $this->activitySplitRepository->findBy($activityId, UnitSystem::IMPERIAL);
        $this->assertNotNull($metricSplits->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($imperialSplits->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertCount(1, $metricSplits->toArray());
        $this->assertCount(1, $imperialSplits->toArray());
    }

    public function testProcessHandlesMultipleActivitiesInSingleRun(): void
    {
        $activityIdOne = ActivityId::fromUnprefixed('run-batch-1');
        $activityIdTwo = ActivityId::fromUnprefixed('run-batch-2');
        $this->addActivity($activityIdOne, SportType::RUN);
        $this->addActivity($activityIdTwo, SportType::RUN);
        $this->addStreams($activityIdOne, $this->buildHillyTrackPoints());
        $this->addStreams($activityIdTwo, $this->buildHillyTrackPoints());
        $this->addMetricSplits($activityIdOne, [1000.0]);
        $this->addMetricSplits($activityIdTwo, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splitsOne = $this->activitySplitRepository->findBy($activityIdOne, UnitSystem::METRIC);
        $splitsTwo = $this->activitySplitRepository->findBy($activityIdTwo, UnitSystem::METRIC);
        $this->assertNotNull($splitsOne->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($splitsTwo->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertStringContainsString('Calculated GAP for 2 activities', (string) $output);
    }

    public function testProcessIsIdempotent(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-idempotent');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());
        $this->addMetricSplits($activityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);
        $gapAfterFirstRun = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)
            ->toArray()[0]->getGapPaceInSecondsPerKm();

        $this->calculateGap->process($output);
        $gapAfterSecondRun = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)
            ->toArray()[0]->getGapPaceInSecondsPerKm();

        $this->assertNotNull($gapAfterFirstRun);
        $this->assertNotNull($gapAfterSecondRun);
        $this->assertEqualsWithDelta($gapAfterFirstRun->toFloat(), $gapAfterSecondRun->toFloat(), 0.01);
    }

    public function testProcessFiltersOutNonMovingPoints(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-moving-filter');
        $this->addActivity($activityId, SportType::RUN);

        $latLng = [];
        $altitude = [];
        $time = [];
        $moving = [];
        for ($i = 0; $i < 100; ++$i) {
            $latLng[] = [50.0 + $i * 0.0001, 4.0 + $i * 0.0001];
            $altitude[] = 100.0 + $i * 0.5;
            $time[] = $i * 5;
            $moving[] = 0 === $i % 2;
        }

        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::LAT_LNG)
                ->withData($latLng)
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::ALTITUDE)
                ->withData($altitude)
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::TIME)
                ->withData($time)
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::MOVING)
                ->withData($moving)
                ->build()
        );

        $this->addMetricSplits($activityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNotNull($splits->toArray()[0]->getGapPaceInSecondsPerKm());
    }

    public function testProcessPreservesMovingDurationForRepeatedCoordinates(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-repeated-coordinates');
        $this->addActivity($activityId, SportType::RUN);

        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::LAT_LNG)
                ->withData([
                    [51.0000, 4.0000],
                    [51.0000, 4.0000],
                    [51.0000, 4.0000],
                    [51.0009, 4.0000],
                ])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::ALTITUDE)
                ->withData([10.0, 10.0, 10.0, 10.0])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::TIME)
                ->withData([0, 10, 20, 30])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::MOVING)
                ->withData([true, true, true, true])
                ->build()
        );

        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withDistanceInMeter(100.0)
                ->withAverageSpeed(MetersPerSecond::from(3.333))
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $gapPace = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)
            ->toArray()[0]->getGapPaceInSecondsPerKm();

        $this->assertNotNull($gapPace);
        $this->assertGreaterThan(250.0, $gapPace->toFloat());
        $this->assertLessThan(350.0, $gapPace->toFloat());
    }

    public function testProcessIgnoresGradeStreamWhenAvailable(): void
    {
        $withGradeActivityId = ActivityId::fromUnprefixed('run-grade-stream');
        $withoutGradeActivityId = ActivityId::fromUnprefixed('run-no-grade-stream');
        $this->addActivity($withGradeActivityId, SportType::RUN);
        $this->addActivity($withoutGradeActivityId, SportType::RUN);

        $trackPoints = $this->buildFlatTrackPoints();
        $this->addStreams($withGradeActivityId, $trackPoints);
        $this->addStreams($withoutGradeActivityId, $trackPoints);
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($withGradeActivityId)
                ->withStreamType(StreamType::GRADE)
                ->withData(array_fill(0, count($trackPoints['time']), 50.0))
                ->build()
        );
        $this->addMetricSplits($withGradeActivityId, [1000.0]);
        $this->addMetricSplits($withoutGradeActivityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splitWithGrade = $this->activitySplitRepository->findBy($withGradeActivityId, UnitSystem::METRIC)->toArray()[0];
        $splitWithoutGrade = $this->activitySplitRepository->findBy($withoutGradeActivityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($splitWithGrade->getGapPaceInSecondsPerKm());
        $this->assertNotNull($splitWithoutGrade->getGapPaceInSecondsPerKm());
        $this->assertEqualsWithDelta(
            $splitWithoutGrade->getGapPaceInSecondsPerKm()->toFloat(),
            $splitWithGrade->getGapPaceInSecondsPerKm()->toFloat(),
            0.01,
            'The Strava grade stream is intentionally ignored for split GAP.',
        );
    }

    public function testProcessKeepsExactlyFlatSplitAtActualPace(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-exact-flat');
        $this->addActivity($activityId, SportType::RUN);

        $trackPoints = $this->buildFlatTrackPoints();
        $this->addStreams($activityId, $trackPoints);
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(1000.0 / 995.0))
                ->withElevationDifferenceInMeter(0)
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertEqualsWithDelta(
            $split->getPaceInSecPerKm()->toFloat(),
            $split->getGapPaceInSecondsPerKm()->toFloat(),
            0.01,
            'Exactly flat splits should keep GAP equal to actual pace.',
        );
    }

    public function testProcessKeepsAltitudeDerivedFlatGapCloseToActualPace(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-altitude-flat');
        $this->addActivity($activityId, SportType::RUN);

        $trackPoints = $this->buildFlatTrackPoints();
        $this->addStreams($activityId, $trackPoints);
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(1000.0 / 995.0))
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertLessThan(
            8.0,
            abs($split->getGapPaceInSecondsPerKm()->toFloat() - $split->getPaceInSecPerKm()->toFloat()),
            'Flat altitude-derived GAP should stay close to actual pace when split pace matches stream timing.',
        );
    }

    public function testProcessUsesSegmentGapForRollingTerrainWithFlatNetElevation(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-rolling-net-flat');
        $this->addActivity($activityId, SportType::RUN);

        $this->addStreams($activityId, $this->buildRollingNetFlatTrackPoints());
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(1000.0 / 995.0))
                ->withElevationDifferenceInMeter(0)
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertGreaterThan(
            10.0,
            abs($split->getGapPaceInSecondsPerKm()->toFloat() - $split->getPaceInSecPerKm()->toFloat()),
            'Rolling terrain should keep segment-derived GAP even when split net elevation is flat.',
        );
    }

    public function testProcessAppliesSteepDownhillRebound(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-steep-downhill');
        $this->addActivity($activityId, SportType::RUN);

        $this->addStreams($activityId, $this->buildLinearGradeTrackPoints(-0.30));
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(1000.0 / 995.0))
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertLessThan(
            $split->getPaceInSecPerKm()->toFloat(),
            $split->getGapPaceInSecondsPerKm()->toFloat(),
            'The Strava-like model should rebound on very steep downhill grades.',
        );
    }

    public function testProcessClampsAbsurdlyFastCalculatedGap(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-gap-clamp-fast');
        $this->addActivity($activityId, SportType::RUN);

        $this->addStreams($activityId, $this->buildLinearGradeTrackPoints(0.45, 1));
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(3.0))
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertEqualsWithDelta(
            $split->getPaceInSecPerKm()->toFloat() * 0.5,
            $split->getGapPaceInSecondsPerKm()->toFloat(),
            0.01,
            'Absurdly fast calculated GAP should be clamped to 50% of actual pace.',
        );
    }

    /**
     * @param list<array{float, int, float}> $segments
     * @param list<array{float, float}>      $splits
     * @param list<?float>                   $expectedGapPaces
     */
    #[DataProvider('provideSegmentsToMap')]
    public function testMapSegmentsToSplits(array $segments, array $splits, array $expectedGapPaces): void
    {
        $method = new \ReflectionMethod($this->calculateGap, 'mapSegmentsToSplits');
        $mappedSplits = $method->invoke(
            $this->calculateGap,
            array_map(
                fn (array $segment): GapSegment => GapSegment::create($segment[0], $segment[1], 0.0, $segment[2]),
                $segments,
            ),
            ActivitySplits::fromArray(array_map(
                fn (int $index, array $split): ActivitySplit => ActivitySplitBuilder::fromDefaults()
                    ->withSplitNumber($index + 1)
                    ->withDistanceInMeter($split[0])
                    ->withAverageSpeed(MetersPerSecond::from($split[1]))
                    ->build(),
                array_keys($splits),
                $splits,
            )),
        );

        $actualGapPaces = array_map(
            fn (ActivitySplit $split): ?float => $split->getGapPaceInSecondsPerKm()?->toFloat(),
            $mappedSplits,
        );
        $this->assertSame(array_map(is_null(...), $expectedGapPaces), array_map(is_null(...), $actualGapPaces));
        $this->assertEqualsWithDelta($expectedGapPaces, $actualGapPaces, 0.01);
    }

    /**
     * @return iterable<string, array{list<array{float, int, float}>, list<array{float, float}>, list<?float>}>
     */
    public static function provideSegmentsToMap(): iterable
    {
        yield 'no splits' => [[[1000.0, 250, 1.0]], [], []];
        yield 'zero distance split is left unchanged' => [[[1000.0, 250, 1.0]], [[0.0, 4.0]], [null]];
        yield 'zero total segment distance leaves the split unchanged' => [[[0.0, 250, 1.0]], [[1000.0, 4.0]], [null]];
        yield 'advances past a zero distance split' => [[[1000.0, 250, 1.0]], [[0.0, 4.0], [1000.0, 4.0]], [null, 250.0]];
        yield 'distance within tolerance counts as complete' => [[[999.999995, 250, 1.0]], [[1000.0, 4.0]], [250.0]];
        yield 'partial gps distance completes the final split' => [[[500.0, 125, 1.0]], [[1000.0, 2.0]], [250.0]];
        yield 'zero duration segment falls back to the actual pace' => [[[1000.0, 0, 1.0]], [[1000.0, 4.0]], [250.0]];
        yield 'zero multiplier leaves the split unchanged' => [[[1000.0, 250, 0.0]], [[1000.0, 4.0]], [null]];
        yield 'trailing zero distance split is left unchanged' => [[[1000.0, 250, 1.0]], [[1000.0, 4.0], [0.0, 4.0]], [250.0, null]];
        yield 'one segment is split proportionally across two splits' => [[[1000.0, 300, 1.0]], [[400.0, 4.0], [600.0, 4.0]], [300.0, 300.0]];
        yield 'remaining segment distance carries into the next split' => [[[600.0, 120, 1.0], [400.0, 160, 0.5]], [[800.0, 2.0], [200.0, 2.0]], [285.71, 800.0]];
        yield 'gps distance is scaled across splits without scaling duration' => [[[500.0, 250, 1.0]], [[400.0, 4.0], [600.0, 4.0]], [250.0, 250.0]];
        yield 'short gps distance is scaled to the split distance' => [[[500.0, 250, 1.0]], [[1000.0, 4.0]], [250.0]];
        yield 'long gps distance is scaled to the split distance' => [[[2000.0, 500, 1.0]], [[1000.0, 2.0]], [500.0]];
        yield 'multiple gps segments are scaled into a single split' => [[[1000.0, 250, 1.0], [1000.0, 250, 1.0]], [[1000.0, 2.0]], [500.0]];
        yield 'segment portions with different multipliers are combined' => [[[500.0, 100, 2.0], [500.0, 200, 1.0]], [[1000.0, 4.0]], [200.0]];
    }

    public function testFinalizeSplitGap(): void
    {
        $split = ActivitySplitBuilder::fromDefaults()
            ->withDistanceInMeter(1000.0)
            ->withAverageSpeed(MetersPerSecond::from(4.0))
            ->build();

        $method = new \ReflectionMethod($this->calculateGap, 'finalizeSplitGap');
        $finalizedSplit = $method->invoke($this->calculateGap, $split, 1000.0, 1000.0, 200.0, 800.0);

        $this->assertEqualsWithDelta(250.0, $finalizedSplit->getGapPaceInSecondsPerKm()?->toFloat(), 0.01);
    }

    #[TestWith([1000.0, 250.0, 0.0])]
    #[TestWith([999.0, 250.0, 1000.0])]
    public function testFinalizeSplitGapLeavesSplitUnchanged(float $distanceInSplit, float $durationInSplit, float $adjustedDistanceInSplit): void
    {
        $split = ActivitySplitBuilder::fromDefaults()
            ->withDistanceInMeter(1000.0)
            ->withAverageSpeed(MetersPerSecond::from(4.0))
            ->build();

        $method = new \ReflectionMethod($this->calculateGap, 'finalizeSplitGap');
        $finalizedSplit = $method->invoke($this->calculateGap, $split, 1000.0, $distanceInSplit, $durationInSplit, $adjustedDistanceInSplit);

        $this->assertSame($split, $finalizedSplit);
    }

    #[DataProvider('provideResolveGapPaceScenarios')]
    public function testResolveGapPace(float $calculatedGapPace, float $mappedDistanceInMeter, float $expectedGapPace): void
    {
        $split = ActivitySplitBuilder::fromDefaults()
            ->withDistanceInMeter(1000.0)
            ->withAverageSpeed(MetersPerSecond::from(4.0))
            ->build();

        $method = new \ReflectionMethod($this->calculateGap, 'resolveGapPace');
        $gapPace = $method->invoke($this->calculateGap, $split, $calculatedGapPace, $mappedDistanceInMeter);

        $this->assertInstanceOf(SecPerKm::class, $gapPace);
        $this->assertEqualsWithDelta(
            $expectedGapPace,
            $gapPace->toFloat(),
            0.01,
        );
    }

    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function provideResolveGapPaceScenarios(): iterable
    {
        yield 'infinite calculated gap falls back to actual pace' => [INF, 1000.0, 250.0];
        yield 'NAN calculated gap falls back to actual pace' => [NAN, 1000.0, 250.0];
        yield 'zero mapped distance falls back to actual pace' => [200.0, 0.0, 250.0];
        yield 'zero calculated gap falls back to actual pace' => [0.0, 1000.0, 250.0];
        yield 'negative calculated gap falls back to actual pace' => [-1.0, 1000.0, 250.0];
        yield 'calculated gap inside clamp bounds is preserved' => [240.0, 1000.0, 240.0];
        yield 'exact lower clamp boundary is preserved' => [250.0 * 0.5, 1000.0, 250.0 * 0.5];
        yield 'exact upper clamp boundary is preserved' => [250.0 * 1.6, 1000.0, 250.0 * 1.6];
        yield 'below lower boundary clamps to 50% of actual pace' => [250.0 * 0.49, 1000.0, 250.0 * 0.5];
        yield 'above upper boundary clamps to 160% of actual pace' => [250.0 * 1.61, 1000.0, 250.0 * 1.6];
    }

    public function testProcessDoesNotCapSteepUphillToOldLinearBenefit(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-steep-uphill');
        $this->addActivity($activityId, SportType::RUN);

        $this->addStreams($activityId, $this->buildLinearGradeTrackPoints(0.10));
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber(1)
                ->withDistanceInMeter(1000.0)
                ->withAverageSpeed(MetersPerSecond::from(1000.0 / 995.0))
                ->build()
        );

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $split = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray()[0];
        $this->assertNotNull($split->getGapPaceInSecondsPerKm());
        $this->assertLessThan(
            $split->getPaceInSecPerKm()->toFloat() * 0.84,
            $split->getGapPaceInSecondsPerKm()->toFloat(),
            'Steep uphill GAP should use the segment metabolic multiplier instead of the old 16% linear cap.',
        );
    }

    public function testProcessWithUphillProducesSlowerGapThanFlat(): void
    {
        $flatActivityId = ActivityId::fromUnprefixed('run-flat');
        $uphillActivityId = ActivityId::fromUnprefixed('run-uphill');

        $this->addActivity($flatActivityId, SportType::RUN);
        $this->addActivity($uphillActivityId, SportType::RUN);

        $this->addStreams($flatActivityId, $this->buildFlatTrackPoints());
        $this->addStreams($uphillActivityId, $this->buildUphillTrackPoints());

        $this->addMetricSplits($flatActivityId, [1000.0]);
        $this->addMetricSplits($uphillActivityId, [1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $flatGap = $this->activitySplitRepository->findBy($flatActivityId, UnitSystem::METRIC)
            ->toArray()[0]->getGapPaceInSecondsPerKm();
        $uphillGap = $this->activitySplitRepository->findBy($uphillActivityId, UnitSystem::METRIC)
            ->toArray()[0]->getGapPaceInSecondsPerKm();

        $this->assertNotNull($flatGap);
        $this->assertNotNull($uphillGap);
        $this->assertLessThanOrEqual(
            $flatGap->toFloat(),
            $uphillGap->toFloat(),
            'Uphill GAP should be at least as fast as the flat equivalent at the same speed.',
        );
    }

    public function testProcessHandlesNearZeroDistanceSplit(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-tiny-split');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());

        // A normal split followed by a near-zero distance split.
        // After segments fill the first split, the while loop advances to the
        // second split where $remainingInSplit = 0.000001 <= 0.00001,
        // triggering the early-finalize guard.
        $this->addMetricSplits($activityId, [1000.0, 0.000001]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNotNull($splits->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertNull($splits->toArray()[1]->getGapPaceInSecondsPerKm());
    }

    public function testProcessScalesGpsDistanceToFillAllSplits(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-scaled-distance-fills-splits');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildHillyTrackPoints());

        // Track points produce less GPS distance than the three split distances.
        // The mapper scales GPS distance to split distance, so all valid splits
        // are completed through finalizeSplitGap().
        $this->addMetricSplits($activityId, [1000.0, 1000.0, 1000.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC);
        $this->assertNotNull($splits->toArray()[0]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($splits->toArray()[1]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($splits->toArray()[2]->getGapPaceInSecondsPerKm());
    }

    public function testProcessMapsOneLongSegmentAcrossMultipleSplits(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-long-segment-multiple-splits');
        $this->addActivity($activityId, SportType::RUN);
        $this->addRawStreams(
            activityId: $activityId,
            latLng: [[50.0, 4.0], [50.018, 4.0]],
            altitude: [100.0, 100.0],
            time: [0, 20],
        );
        $this->addMetricSplits($activityId, [500.0, 500.0]);

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray();
        $this->assertNotNull($splits[0]->getGapPaceInSecondsPerKm());
        $this->assertNotNull($splits[1]->getGapPaceInSecondsPerKm());
    }

    public function testProcessKeepsGapCloseToActualPaceOnGentleRollingTerrain(): void
    {
        $activityId = ActivityId::fromUnprefixed('run-gentle-rolling');
        $this->addActivity($activityId, SportType::RUN);
        $this->addStreams($activityId, $this->buildGentleRollingTrackPoints());
        foreach ([1, 2] as $splitNumber) {
            $this->activitySplitRepository->add(
                ActivitySplitBuilder::fromDefaults()
                    ->withActivityId($activityId)
                    ->withUnitSystem(UnitSystem::METRIC)
                    ->withSplitNumber($splitNumber)
                    ->withDistanceInMeter(1000.0)
                    ->withAverageSpeed(MetersPerSecond::from(1000.0 / 657.0))
                    ->build()
            );
        }

        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $splits = $this->activitySplitRepository->findBy($activityId, UnitSystem::METRIC)->toArray();

        foreach ($splits as $split) {
            $gapPace = $split->getGapPaceInSecondsPerKm();
            $this->assertNotNull($gapPace);
            $this->assertLessThan(
                60.0,
                abs($gapPace->toFloat() - $split->getPaceInSecPerKm()->toFloat()),
                'GAP should stay reasonably close to actual pace on gentle terrain.',
            );
        }
    }

    public function testProcessWithNoActivitiesToProcess(): void
    {
        $output = new SpyOutput();
        $this->calculateGap->process($output);

        $this->assertSame('', (string) $output, 'a step that calculated nothing should stay silent');
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->calculateGap = $this->getContainer()->get(CalculateGap::class);
        $this->activitySplitRepository = $this->getContainer()->get(ActivitySplitRepository::class);
        $this->activityStreamRepository = $this->getContainer()->get(ActivityStreamRepository::class);
        $this->activityRepository = $this->getContainer()->get(ActivityRepository::class);
    }

    private function addActivity(ActivityId $activityId, SportType $sportType): void
    {
        $this->activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withSportType($sportType)
                ->build(),
            [],
        ));
    }

    /**
     * @param list<float> $splitDistances
     */
    private function addMetricSplits(ActivityId $activityId, array $splitDistances): void
    {
        foreach ($splitDistances as $index => $distance) {
            $this->activitySplitRepository->add(
                ActivitySplitBuilder::fromDefaults()
                    ->withActivityId($activityId)
                    ->withUnitSystem(UnitSystem::METRIC)
                    ->withSplitNumber($index + 1)
                    ->withDistanceInMeter($distance)
                    ->build()
            );
        }
    }

    private function addMetricSplitWithSpeed(ActivityId $activityId, float $distanceInMeters, float $metersPerSecond, int $splitNumber = 1): void
    {
        $this->activitySplitRepository->add(
            ActivitySplitBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withUnitSystem(UnitSystem::METRIC)
                ->withSplitNumber($splitNumber)
                ->withDistanceInMeter($distanceInMeters)
                ->withAverageSpeed(MetersPerSecond::from($metersPerSecond))
                ->build()
        );
    }

    /**
     * @param list<mixed> $latLng
     * @param list<float> $altitude
     * @param list<int>   $time
     * @param list<bool>  $moving
     */
    private function addRawStreams(ActivityId $activityId, array $latLng, array $altitude, array $time, array $moving = []): void
    {
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::LAT_LNG)
                ->withData($latLng)
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::ALTITUDE)
                ->withData($altitude)
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::TIME)
                ->withData($time)
                ->build()
        );
        if ([] === $moving) {
            return;
        }

        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::MOVING)
                ->withData($moving)
                ->build()
        );
    }

    /**
     * @param array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>} $trackPoints
     */
    private function addStreams(ActivityId $activityId, array $trackPoints): void
    {
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::LAT_LNG)
                ->withData($trackPoints['latLng'])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::ALTITUDE)
                ->withData($trackPoints['altitude'])
                ->build()
        );
        $this->activityStreamRepository->add(
            ActivityStreamBuilder::fromDefaults()
                ->withActivityId($activityId)
                ->withStreamType(StreamType::TIME)
                ->withData($trackPoints['time'])
                ->build()
        );
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildHillyTrackPoints(): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 200; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0 + $i * 0.00009];
            $altitude[] = 100.0 + 30.0 * sin($i * 0.05);
            $time[] = $i * 5;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildFlatTrackPoints(): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 200; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0];
            $altitude[] = 100.0;
            $time[] = $i * 5;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildUphillTrackPoints(): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 200; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0];
            $altitude[] = 100.0 + $i * 1.5;
            $time[] = $i * 5;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildLinearGradeTrackPoints(float $grade, int $timeStepInSeconds = 5): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 200; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0];
            $altitude[] = 100.0 + ($i * 10.0 * $grade);
            $time[] = $i * $timeStepInSeconds;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildRollingNetFlatTrackPoints(): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 200; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0];
            $altitude[] = 100.0 + 25.0 * sin((2.0 * M_PI * $i) / 199.0);
            $time[] = $i * 5;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }

    /**
     * @return array{latLng: list<array{float, float}>, altitude: list<float>, time: list<int>}
     */
    private function buildGentleRollingTrackPoints(): array
    {
        $latLng = [];
        $altitude = [];
        $time = [];

        for ($i = 0; $i < 220; ++$i) {
            $latLng[] = [50.0 + $i * 0.00009, 4.0];
            $altitude[] = 100.0 + 0.5 * sin($i * 0.08);
            $time[] = $i * 6;
        }

        return ['latLng' => $latLng, 'altitude' => $altitude, 'time' => $time];
    }
}
