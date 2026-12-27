<?php

declare(strict_types=1);

namespace App\Domain\Import\RefreshFromFiles;

use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Lap\ActivityLapRepository;
use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Import\StoredActivityFiles;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\Exception\EntityNotFound;

final readonly class RefreshActivitiesFromFilesCommandHandler implements CommandHandler
{
    public function __construct(
        private StoredActivityFiles $storedActivityFiles,
        private ActivityRepository $activityRepository,
        private ActivityLapRepository $activityLapRepository,
        private ActivityFieldsToRefresh $activityFieldsToRefresh,
        private ImportDataLock $importDataLock,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof RefreshActivitiesFromFiles);

        $output = $command->getOutput();
        $output->writeln('Refreshing activities from stored files...');

        $fields = $this->activityFieldsToRefresh->find();
        $countRefreshed = 0;

        foreach ($this->storedActivityFiles->parse(static function (string $failure) use ($output): void {
            $output->writeln(sprintf('  => <error>Could not refresh %s</error>', $failure));
        }) as $activityId => $parsedActivityFile) {
            $this->importDataLock->heartbeat();

            try {
                $activityWithRawData = $this->activityRepository->findWithRawData($activityId);
            } catch (EntityNotFound) {
                continue;
            }

            $activity = $activityWithRawData->getActivity();
            foreach ($fields as $field) {
                if (RefreshableActivityField::LAPS === $field) {
                    $this->activityLapRepository->deleteForActivity($activityId);
                    foreach ($parsedActivityFile->getLaps() as $lap) {
                        $this->activityLapRepository->add($lap->withActivityId($activityId));
                    }

                    continue;
                }

                $activity = match ($field) {
                    RefreshableActivityField::DESCENT => $activity->withDescent($parsedActivityFile->getActivity()->getDescent()),
                    RefreshableActivityField::WORKOUT_RPE => $activity->withWorkoutRpe($parsedActivityFile->getActivity()->getWorkoutRpe()),
                    RefreshableActivityField::WORKOUT_FEEL => $activity->withWorkoutFeel($parsedActivityFile->getActivity()->getRawWorkoutFeel()),
                    RefreshableActivityField::AVERAGE_HEART_RATE => $activity->withAverageHeartRate($parsedActivityFile->getActivity()->getAverageHeartRate()),
                };
            }

            $this->activityRepository->update(ActivityWithRawData::fromState(
                activity: $activity,
                rawData: $activityWithRawData->getRawData(),
            ));
            ++$countRefreshed;
            $output->writeln(sprintf(
                '  => Refreshed activity "%s - %s"',
                $activity->getName(),
                $activity->getStartDate()->format('d-m-Y'),
            ));
        }

        $this->activityFieldsToRefresh->clear();

        $output->writeln(sprintf('  => Refreshed %d activities from stored files', $countRefreshed));
    }
}
