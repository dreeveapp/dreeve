<?php

declare(strict_types=1);

namespace App\Application\Import\FileImport\ImportActivityFiles;

use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\ActivityImportContext;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\ImportActivityFileStep;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\SkipDuplicateActivity;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Lap\ActivityLapRepository;
use App\Domain\Activity\Scan\ActivityScan;
use App\Domain\Activity\Scan\ActivityScanRepository;
use App\Domain\Activity\Scan\ActivityScanType;
use App\Domain\Activity\Shifting\ActivityDrivetrainUsageRepository;
use App\Domain\Activity\Stream\ActivityStreamRepository;
use App\Domain\Import\ActivityFileName;
use App\Domain\Import\FileImport;
use App\Domain\Import\FileImportId;
use App\Domain\Import\FileImportRepository;
use App\Domain\Import\FileImportStatus;
use App\Domain\Import\FileParser\CouldNotParseActivityFile;
use App\Domain\Import\FileParser\FitFileSplitter;
use App\Domain\Import\FileParser\RawActivityFile;
use App\Domain\Import\FileParser\UnsupportedFileType;
use App\Domain\Import\InvalidActivityFileName;
use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Import\SupportedFileExtension;
use App\Domain\Import\WatchDirectory;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\Time\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ImportActivityFilesCommandHandler implements CommandHandler
{
    /**
     * @param iterable<ImportActivityFileStep> $steps
     */
    public function __construct(
        private WatchDirectory $watchDirectory,
        #[AutowireIterator('app.activity_import_file.pipeline_step')]
        private iterable $steps,
        private ActivityRepository $activityRepository,
        private ActivityStreamRepository $activityStreamRepository,
        private ActivityScanRepository $activityScanRepository,
        private ActivityLapRepository $activityLapRepository,
        private ActivityDrivetrainUsageRepository $activityDrivetrainUsageRepository,
        private FileImportRepository $fileImportRepository,
        private ImportDataLock $importDataLock,
        private FitFileSplitter $fitFileSplitter,
        private Clock $clock,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof ImportActivityFiles);
        $output = $command->getOutput();
        $output->writeln('Importing activity files...');

        if (!$this->watchDirectory->exists()) {
            $output->writeln('  => No "watch" directory found, nothing to import');

            return;
        }

        foreach ($this->watchDirectory->listFiles()->toArray() as $item) {
            $filePath = $this->watchDirectory->getAbsolutePathFor($item);
            if (SupportedFileExtension::FIT->value !== $filePath->getExtension()) {
                continue;
            }

            $this->importDataLock->heartbeat();
            $legs = $this->fitFileSplitter->split($this->watchDirectory->readFile($filePath));
            if ([] === $legs) {
                continue;
            }

            try {
                $legFileNames = array_map(
                    static fn (int $index, array $leg): ActivityFileName => ActivityFileName::fromString(
                        sprintf('%s-%d-%s.fit', $filePath->getFilenameWithoutExtension(), $index + 1, $leg['sport'])
                    ),
                    array_keys($legs),
                    $legs,
                );
            } catch (InvalidActivityFileName) {
                continue;
            }

            foreach ($legs as $index => $leg) {
                $this->watchDirectory->writeFile(
                    filename: $legFileNames[$index],
                    contents: $leg['contents'],
                );
            }
            $this->watchDirectory->deleteFile($filePath);

            $output->writeln(sprintf('  => Split "%s" into %d activity files', $filePath->getFilename(), count($legs)));
        }

        $countImported = 0;
        $countSkipped = 0;

        $files = $this->watchDirectory->listFiles()->toArray();
        $countTotalFilesInWatchDirectory = count($files);
        $delta = 0;
        foreach ($files as $item) {
            $this->importDataLock->heartbeat();
            ++$delta;
            $filePath = $this->watchDirectory->getAbsolutePathFor($item);
            $context = ActivityImportContext::create($filePath);

            try {
                foreach ($this->steps as $step) {
                    $context = $step->process($context);
                }
            } catch (SkipDuplicateActivity) {
                $this->watchDirectory->deleteFile($filePath);
                $this->fileImportRepository->add(FileImport::create(
                    fileImportId: FileImportId::random(),
                    originalFilename: $context->getFilePath()->getFilename(),
                    source: $context->getImportSource(),
                    status: FileImportStatus::SKIPPED,
                    errorMessage: 'Skipped, activity was already imported',
                    activityId: null,
                    importedOn: $this->clock->now(),
                ));

                $output->writeln(sprintf('  => [%d/%d] Skipping "%s", activity was already imported', $delta, $countTotalFilesInWatchDirectory, $filePath->getFilename()));
                ++$countSkipped;
                continue;
            } catch (UnsupportedFileType) {
                $output->writeln(sprintf('  => [%d/%d] Skipping "%s", unsupported file type', $delta, $countTotalFilesInWatchDirectory, $filePath->getFilename()));
                ++$countSkipped;
                continue;
            } catch (CouldNotParseActivityFile $e) {
                $this->fileImportRepository->add(FileImport::createFromRawFile(
                    fileImportId: FileImportId::random(),
                    file: $e->getActivityFile(),
                    source: $context->getImportSource(),
                    status: FileImportStatus::FAILED,
                    errorMessage: $e->getMessage(),
                    activityId: null,
                    importedOn: $this->clock->now(),
                ));
                $this->watchDirectory->deleteFile($filePath);

                $output->writeln(sprintf('  => <error>[%d/%d] Could not import "%s": %s</error>', $delta, $countTotalFilesInWatchDirectory, $filePath->getFilename(), $e->getMessage()));
                $command->getFailedFileImports()->increment();
                continue;
            }

            $activity = $context->getActivity() ?? throw new \RuntimeException('Activity not set on $context');
            $activityId = $activity->getId();

            $this->activityRepository->add(ActivityWithRawData::fromState(
                activity: $activity,
                rawData: [],
            ));
            $command->getImportedActivities()->add($activity);

            foreach ($context->getStreams() as $stream) {
                $this->activityStreamRepository->add($stream);
            }
            $this->activityScanRepository->add(ActivityScan::create(activityId: $activityId, type: ActivityScanType::STREAMS));

            foreach ($context->getLaps() as $lap) {
                $this->activityLapRepository->add($lap);
            }

            foreach ($context->getDrivetrainUsages() as $drivetrainUsage) {
                $this->activityDrivetrainUsageRepository->add($drivetrainUsage);
            }

            $file = $context->getFile();
            assert($file instanceof RawActivityFile);

            $this->fileImportRepository->add(FileImport::createFromRawFile(
                fileImportId: FileImportId::random(),
                file: $file,
                source: $activity->getImportSource(),
                status: FileImportStatus::SUCCESS,
                errorMessage: null,
                activityId: $activityId,
                importedOn: $this->clock->now(),
            ));

            $this->watchDirectory->deleteFile($filePath);

            $output->writeln(sprintf(
                '  => [%d/%d] Imported "%s" as activity "%s - %s"',
                $delta,
                $countTotalFilesInWatchDirectory,
                $filePath->getFilename(),
                $activity->getName(),
                $activity->getStartDate()->format('d-m-Y'),
            ));
            ++$countImported;
        }

        $output->writeln(sprintf(
            '  => Imported %d, skipped %d, failed %d activity file(s)',
            $countImported,
            $countSkipped,
            count($command->getFailedFileImports()),
        ));
    }
}
