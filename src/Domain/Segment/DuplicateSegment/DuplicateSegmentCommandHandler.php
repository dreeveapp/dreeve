<?php

declare(strict_types=1);

namespace App\Domain\Segment\DuplicateSegment;

use App\Domain\Segment\Segment;
use App\Domain\Segment\SegmentId;
use App\Domain\Segment\SegmentRepository;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;

final readonly class DuplicateSegmentCommandHandler implements CommandHandler
{
    public function __construct(
        private SegmentRepository $segmentRepository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof DuplicateSegment);

        try {
            $segment = $this->segmentRepository->find($command->getSegmentId());
        } catch (EntityNotFound) {
            throw CouldNotProcessCommand::withReason('The segment does not exist.');
        }

        if ($segment->getType()->isImported()) {
            throw CouldNotProcessCommand::withReason('Segments imported from Strava cannot be duplicated.');
        }

        if ($segment->getMatchingSportTypes()->has($command->getSportType())) {
            throw CouldNotProcessCommand::withReason('The segment already matches this sport type.');
        }

        $polyline = $segment->getPolyline();
        assert($polyline instanceof EncodedPolyline);

        $this->segmentRepository->add(Segment::createCustom(
            segmentId: SegmentId::random(),
            name: $command->getName(),
            sportType: $command->getSportType(),
            distance: $segment->getDistance(),
            maxGradient: $segment->getMaxGradient(),
            averageGradient: $segment->getAverageGradient(),
            isFavourite: $command->isFavourite(),
            countryCode: $segment->getCountryCode(),
            polyline: $polyline,
        ));
    }
}
