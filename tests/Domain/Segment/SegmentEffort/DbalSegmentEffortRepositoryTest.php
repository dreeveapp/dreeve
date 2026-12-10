<?php

declare(strict_types=1);

namespace App\Tests\Domain\Segment\SegmentEffort;

use App\Domain\Activity\ActivityId;
use App\Domain\Segment\SegmentEffort\DbalSegmentEffortRepository;
use App\Domain\Segment\SegmentEffort\SegmentEffort;
use App\Domain\Segment\SegmentEffort\SegmentEffortId;
use App\Domain\Segment\SegmentEffort\SegmentEffortRepository;
use App\Domain\Segment\SegmentEffort\SegmentEfforts;
use App\Domain\Segment\SegmentEffort\SegmentEffortsWereDeleted;
use App\Domain\Segment\SegmentEffort\SegmentEffortWasAdded;
use App\Domain\Segment\SegmentId;
use App\Domain\Segment\SegmentIds;
use App\Domain\Segment\SegmentRepository;
use App\Domain\Segment\SegmentType;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\ValueObject\String\Name;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Segment\SegmentBuilder;
use App\Tests\Infrastructure\Eventing\SpyEventBus;

class DbalSegmentEffortRepositoryTest extends ContainerTestCase
{
    private SegmentEffortRepository $segmentEffortRepository;
    private SpyEventBus $eventBus;

    public function testFindAndSave(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        $segmentEffort = SegmentEffortBuilder::fromDefaults()
            ->withRank(1)
            ->build();
        $this->segmentEffortRepository->add($segmentEffort);

        $this->assertEquals(
            $segmentEffort,
            $this->segmentEffortRepository->find($segmentEffort->getId())
        );
    }

    public function testItShouldThrowWhenNotFound(): void
    {
        $this->expectExceptionObject(new EntityNotFound('segmentEffort "segmentEffort-1" not found'));
        $this->segmentEffortRepository->find(SegmentEffortId::fromUnprefixed('1'));
    }

    public function testFindTopXBySegmentId(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        $segmentEffortOne = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('1'))
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withRank(1)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortOne);

        $segmentEffortTwo = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('2'))
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withRank(2)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortTwo);

        $segmentEffortThree = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('3'))
            ->withSegmentId(SegmentId::fromUnprefixed('2'))
            ->withRank(null)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortThree);

        $this->assertEquals(
            SegmentEfforts::fromArray([$segmentEffortOne, $segmentEffortTwo]),
            $this->segmentEffortRepository->findTopXBySegmentId($segmentEffortOne->getSegmentId(), 10)
        );
    }

    public function testFindAndCountBySegmentId(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        $segmentEffortOne = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('1'))
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withStartDateTime(SerializableDateTime::fromString('2026-02-02 00:00:00'))
            ->withRank(1)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortOne);

        $segmentEffortTwo = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('2'))
            ->withStartDateTime(SerializableDateTime::fromString('2026-02-01 00:00:00'))
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withRank(2)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortTwo);

        $segmentEffortThree = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('3'))
            ->withSegmentId(SegmentId::fromUnprefixed('2'))
            ->withRank(null)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortThree);

        $this->assertEquals(
            SegmentEfforts::fromArray([$segmentEffortOne, $segmentEffortTwo]),
            $this->segmentEffortRepository->findBySegmentId($segmentEffortOne->getSegmentId())
        );
    }

    public function testFindByActivityId(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        $segmentEffortOne = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('1'))
            ->withActivityId(ActivityId::fromUnprefixed('1'))
            ->withRank(1)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortOne);

        $segmentEffortTwo = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('2'))
            ->withActivityId(ActivityId::fromUnprefixed('1'))
            ->withRank(2)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortTwo);

        $segmentEffortThree = SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('3'))
            ->withActivityId(ActivityId::fromUnprefixed('2'))
            ->withRank(null)
            ->build();
        $this->segmentEffortRepository->add($segmentEffortThree);

        $this->assertEquals(
            SegmentEfforts::fromArray([$segmentEffortOne, $segmentEffortTwo]),
            $this->segmentEffortRepository->findByActivityId($segmentEffortOne->getActivityId())
        );
    }

    public function testItRanksAnEffortAgainstEveryOtherEffortOnTheSameSegment(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('2'))
            ->withName(Name::fromString('Segment One'))
            ->build());
        // Two segments, ridden by three activities, so ranks only come out right when efforts
        // of other activities are taken into account.
        foreach ([[1, 1, 1, 300], [2, 1, 2, 100], [3, 1, 3, 200], [4, 2, 1, 60], [5, 2, 2, 30]] as [$effortId, $segmentId, $activityId, $elapsedTime]) {
            $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
                ->withSegmentEffortId(SegmentEffortId::fromUnprefixed((string) $effortId))
                ->withSegmentId(SegmentId::fromUnprefixed((string) $segmentId))
                ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                ->withElapsedTimeInSeconds($elapsedTime)
                ->build());
        }

        $this->assertEquals(
            [3, 2],
            $this->segmentEffortRepository->findByActivityId(ActivityId::fromUnprefixed('1'))
                ->map(fn (SegmentEffort $segmentEffort): ?int => $segmentEffort->getRank())
        );

        $this->assertEquals(
            [1, 2, 3],
            $this->segmentEffortRepository->findTopXBySegmentId(SegmentId::fromUnprefixed('1'), 10)
                ->map(fn (SegmentEffort $segmentEffort): ?int => $segmentEffort->getRank())
        );

        $this->assertEquals(
            3,
            $this->segmentEffortRepository->find(SegmentEffortId::fromUnprefixed('1'))->getRank()
        );
    }

    public function testDelete(): void
    {
        $segmentEffortOne = SegmentEffortBuilder::fromDefaults()->build();
        $this->segmentEffortRepository->add($segmentEffortOne);

        $segmentEffortTwo = SegmentEffortBuilder::fromDefaults()
            ->withActivityId(ActivityId::random())
            ->withSegmentEffortId(SegmentEffortId::random())->build();
        $this->segmentEffortRepository->add($segmentEffortTwo);

        $this->assertEquals(
            2,
            $this->getConnection()->executeQuery('SELECT COUNT(*) FROM SegmentEffort')->fetchOne()
        );

        $this->segmentEffortRepository->deleteForActivity($segmentEffortOne->getActivityId());
        $this->assertEquals(
            1,
            $this->getConnection()->executeQuery('SELECT COUNT(*) FROM SegmentEffort')->fetchOne()
        );
    }

    public function testItReadsTheNameFromTheSegment(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Kwaremont'))
            ->build());
        $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
            ->withSegmentEffortId(SegmentEffortId::fromUnprefixed('1'))
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withActivityId(ActivityId::fromUnprefixed('1'))
            ->build());

        $this->assertSame('Kwaremont', $this->segmentEffortRepository->find(SegmentEffortId::fromUnprefixed('1'))->getName());
        $this->assertSame('Kwaremont', $this->segmentEffortRepository->findBySegmentId(SegmentId::fromUnprefixed('1'))->getFirst()?->getName());
        $this->assertSame('Kwaremont', $this->segmentEffortRepository->findTopXBySegmentId(SegmentId::fromUnprefixed('1'), 1)->getFirst()?->getName());
        $this->assertSame('Kwaremont', $this->segmentEffortRepository->findByActivityId(ActivityId::fromUnprefixed('1'))->getFirst()?->getName());
    }

    public function testDeleteForActivityAndSegmentType(): void
    {
        $segmentRepository = $this->getContainer()->get(SegmentRepository::class);
        $segmentRepository->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withType(SegmentType::CUSTOM)
            ->build());
        $segmentRepository->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('2'))
            ->withType(SegmentType::IMPORTED)
            ->build());
        foreach ([[1, 1, 1], [2, 2, 1], [3, 1, 2]] as [$effortId, $segmentId, $activityId]) {
            $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
                ->withSegmentEffortId(SegmentEffortId::fromUnprefixed((string) $effortId))
                ->withSegmentId(SegmentId::fromUnprefixed((string) $segmentId))
                ->withActivityId(ActivityId::fromUnprefixed((string) $activityId))
                ->build());
        }

        $this->segmentEffortRepository->deleteForActivityAndSegmentType(ActivityId::fromUnprefixed('1'), SegmentType::CUSTOM);

        $this->assertEquals(
            ['segmentEffort-2', 'segmentEffort-3'],
            $this->getConnection()->executeQuery('SELECT segmentEffortId FROM SegmentEffort ORDER BY segmentEffortId')->fetchFirstColumn()
        );
        $this->assertEquals(
            [new SegmentEffortsWereDeleted(SegmentIds::fromArray([SegmentId::fromUnprefixed('1')]))],
            $this->eventBus->getPublishedEvents()
        );
    }

    public function testItDoesNotPublishWhenTheActivityHadNoEffortsOnSegmentsOfThatType(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withType(SegmentType::IMPORTED)
            ->build());
        $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withActivityId(ActivityId::fromUnprefixed('1'))
            ->build());

        $this->segmentEffortRepository->deleteForActivityAndSegmentType(ActivityId::fromUnprefixed('1'), SegmentType::CUSTOM);

        $this->assertEquals(
            1,
            $this->getConnection()->executeQuery('SELECT COUNT(*) FROM SegmentEffort')->fetchOne()
        );
        $this->assertEmpty($this->eventBus->getPublishedEvents());
    }

    public function testDeleteForSegment(): void
    {
        foreach ([[1, 1], [2, 2], [3, 1]] as [$effortId, $segmentId]) {
            $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
                ->withSegmentEffortId(SegmentEffortId::fromUnprefixed((string) $effortId))
                ->withSegmentId(SegmentId::fromUnprefixed((string) $segmentId))
                ->build());
        }

        $this->segmentEffortRepository->deleteForSegment(SegmentId::fromUnprefixed('1'));

        $this->assertEquals(
            ['segmentEffort-2'],
            $this->getConnection()->executeQuery('SELECT segmentEffortId FROM SegmentEffort')->fetchFirstColumn()
        );
        $this->assertEquals(
            [new SegmentEffortsWereDeleted(SegmentIds::fromArray([SegmentId::fromUnprefixed('1')]))],
            $this->eventBus->getPublishedEvents()
        );
    }

    public function testItDoesNotPublishWhenTheSegmentHadNoEfforts(): void
    {
        $this->segmentEffortRepository->deleteForSegment(SegmentId::fromUnprefixed('1'));

        $this->assertEmpty($this->eventBus->getPublishedEvents());
    }

    public function testItPublishesTheSegmentThatWasRiddenWhenAnEffortIsAdded(): void
    {
        $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('7'))
            ->buildAsNewlyCreated());

        $this->assertEquals(
            [new SegmentEffortWasAdded(SegmentId::fromUnprefixed('7'))],
            $this->eventBus->getPublishedEvents()
        );
    }

    public function testItDoesNotPublishWhenAnEffortIsMerelyHydratedAndStored(): void
    {
        $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()->build());

        $this->assertEmpty($this->eventBus->getPublishedEvents());
    }

    public function testItPublishesEverySegmentTheDeletedEffortsBelongedTo(): void
    {
        foreach ([[1, 1], [2, 2], [3, 1]] as [$effortId, $segmentId]) {
            $this->segmentEffortRepository->add(SegmentEffortBuilder::fromDefaults()
                ->withSegmentEffortId(SegmentEffortId::fromUnprefixed((string) $effortId))
                ->withSegmentId(SegmentId::fromUnprefixed((string) $segmentId))
                ->build());
        }
        $this->eventBus->getPublishedEvents();

        $this->segmentEffortRepository->deleteForActivity(ActivityId::fromUnprefixed('1'));

        $this->assertEquals(
            [new SegmentEffortsWereDeleted(SegmentIds::fromArray([
                SegmentId::fromUnprefixed('1'),
                SegmentId::fromUnprefixed('2'),
            ]))],
            $this->eventBus->getPublishedEvents()
        );
    }

    public function testItDoesNotPublishWhenTheActivityHadNoEfforts(): void
    {
        $this->segmentEffortRepository->deleteForActivity(ActivityId::fromUnprefixed('1'));

        $this->assertEmpty($this->eventBus->getPublishedEvents());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->eventBus = new SpyEventBus();
        $this->segmentEffortRepository = new DbalSegmentEffortRepository(
            $this->getConnection(),
            $this->eventBus,
        );
    }
}
