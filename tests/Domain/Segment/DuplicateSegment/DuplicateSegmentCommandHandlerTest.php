<?php

declare(strict_types=1);

namespace App\Tests\Domain\Segment\DuplicateSegment;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Segment\DuplicateSegment\DuplicateSegment;
use App\Domain\Segment\SegmentId;
use App\Domain\Segment\SegmentRepository;
use App\Domain\Segment\SegmentType;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Infrastructure\ValueObject\String\Name;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Segment\SegmentBuilder;

class DuplicateSegmentCommandHandlerTest extends ContainerTestCase
{
    private CommandBus $commandBus;

    public function testHandle(): void
    {
        $polyline = EncodedPolyline::fromCoordinates([[51.2, 4.4], [51.21, 4.41]]);
        $original = SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withName(Name::fromString('Kwaremont'))
            ->withSportType(SportType::WALK)
            ->withDistance(Kilometer::from(2))
            ->withMaxGradient(11.6)
            ->withAverageGradient(4.2)
            ->withIsFavourite(false)
            ->withDetailsHaveBeenImported(true)
            ->withPolyline($polyline)
            ->withStartingCoordinate($polyline->getStartingCoordinate())
            ->withType(SegmentType::CUSTOM)
            ->build();
        $this->getContainer()->get(SegmentRepository::class)->add($original);

        $this->commandBus->dispatch(DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => 'Kwaremont (run)',
            'sportType' => 'Run',
            'isFavourite' => true,
        ])));

        $copyId = SegmentId::fromString($this->getConnection()->fetchOne('SELECT segmentId FROM Segment WHERE segmentId != :segmentId', [
            'segmentId' => 'segment-1',
        ]));
        $copy = $this->getContainer()->get(SegmentRepository::class)->find($copyId);

        $this->assertEquals(Name::fromString('Kwaremont (run)'), $copy->getName());
        $this->assertSame(SportType::RUN, $copy->getSportType());
        $this->assertTrue($copy->isFavourite());
        $this->assertSame(SegmentType::CUSTOM, $copy->getType());
        $this->assertEquals($polyline, $copy->getPolyline());
        $this->assertEquals($polyline->getStartingCoordinate(), $copy->getStartingCoordinate());
        $this->assertEquals(Kilometer::from(2), $copy->getDistance());
        $this->assertSame(11.6, $copy->getMaxGradient());
        $this->assertSame(4.2, $copy->getAverageGradient());
        $this->assertSame('BE', $copy->getCountryCode());

        $this->assertEquals($original, $this->getContainer()->get(SegmentRepository::class)->find(SegmentId::fromUnprefixed('1')));
    }

    public function testHandleThrowsForASportTypeTheSegmentAlreadyMatches(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withSportType(SportType::WALK)
            ->withType(SegmentType::CUSTOM)
            ->build());

        $this->expectExceptionObject(CouldNotProcessCommand::withReason('The segment already matches this sport type.'));

        $this->commandBus->dispatch(DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => 'Kwaremont',
            'sportType' => 'Hike',
        ])));
    }

    public function testHandleThrowsForAnImportedSegment(): void
    {
        $this->getContainer()->get(SegmentRepository::class)->add(SegmentBuilder::fromDefaults()
            ->withSegmentId(SegmentId::fromUnprefixed('1'))
            ->withType(SegmentType::IMPORTED)
            ->build());

        $this->expectExceptionObject(CouldNotProcessCommand::withReason('Segments imported from Strava cannot be duplicated.'));

        $this->commandBus->dispatch(DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => 'Kwaremont',
            'sportType' => 'Run',
        ])));
    }

    public function testHandleThrowsWhenSegmentDoesNotExist(): void
    {
        $this->expectExceptionObject(CouldNotProcessCommand::withReason('The segment does not exist.'));

        $this->commandBus->dispatch(DuplicateSegment::fromPayload(Input::from([
            'segmentId' => 'segment-1',
            'name' => 'Kwaremont',
            'sportType' => 'Run',
        ])));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->commandBus = $this->getContainer()->get(CommandBus::class);
    }
}
