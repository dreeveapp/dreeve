<?php

declare(strict_types=1);

namespace App\Console\Import;

use App\Application\AppIsNotReady;
use App\Application\AppStatusChecker;
use App\Application\Import\CalculateActivityMetrics\CalculateActivityMetrics;
use App\Application\Import\FailedFileImports;
use App\Application\Import\FileImport\ImportActivityFiles\ImportActivityFiles;
use App\Application\Import\ImportedActivities;
use App\Application\Import\SendImportSuccessfulNotification\SendImportSuccessfulNotification;
use App\Domain\Import\ImportMode;
use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Import\Lock\ImportDataLockIsAlreadyAcquired;
use App\Domain\Import\WatchDirectory;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\Doctrine\Migrations\RequiresUpToDateDatabaseSchema;
use App\Infrastructure\Logging\LoggableConsoleOutput;
use App\Infrastructure\Time\ResourceUsage\ResourceUsage;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[WithMonologChannel('daemon')]
#[RequiresUpToDateDatabaseSchema]
#[AsCommand(name: RunFileImportConsoleCommand::NAME, description: 'Run file import', aliases: ['app:cron:run-file-import'])]
final class RunFileImportConsoleCommand extends Command
{
    public const string NAME = 'app:import:files';

    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly AppStatusChecker $appStatusChecker,
        private readonly WatchDirectory $watchDirectory,
        private readonly ResourceUsage $resourceUsage,
        private readonly ImportDataLock $importDataLock,
        private readonly LoggerInterface $logger,
        private readonly ImportMode $importMode,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('import', null, InputOption::VALUE_NONE);
        $this->addOption('build', null, InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output = new SymfonyStyle($input, new LoggableConsoleOutput($output, $this->logger));

        if (!$this->importMode->isFiles()) {
            $output->writeln('<comment>Cannot import files. IMPORT_MODE=stravaApi</comment>');

            return Command::SUCCESS;
        }

        $hasFilesToProcess = $this->watchDirectory->hasFilesThatCanBeProcessed();
        if (!$hasFilesToProcess) {
            $output->writeln('No files left to process...');
        }

        $this->resourceUsage->startTimer();

        try {
            $this->importDataLock->acquire();
        } catch (ImportDataLockIsAlreadyAcquired) {
            // Another process is importing data, postpone import.
            $output->writeln('<comment>Postponing file import, another process is importing data.</comment>');

            return Command::SUCCESS;
        }

        $importedActivities = ImportedActivities::empty();
        $failedFileImports = new FailedFileImports();
        try {
            $this->appStatusChecker->ensureIsReadyForFileImport();

            if ($hasFilesToProcess) {
                $this->commandBus->dispatch(new ImportActivityFiles(
                    output: $output,
                    importedActivities: $importedActivities,
                    failedFileImports: $failedFileImports,
                ));
            }
            $this->commandBus->dispatch(new CalculateActivityMetrics($output));
        } catch (AppIsNotReady $e) {
            $this->importDataLock->release();
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->logger->error($e->getMessage());
            $this->importDataLock->release();
            throw $e;
        }

        $this->importDataLock->release();

        $this->resourceUsage->stopTimer();
        if (!$hasFilesToProcess) {
            return Command::SUCCESS;
        }

        $this->commandBus->dispatch(new SendImportSuccessfulNotification(
            importedActivities: $importedActivities,
            numberOfFailedFiles: count($failedFileImports),
        ));

        $output->writeln(sprintf(
            '<info>%s</info>',
            $this->resourceUsage->format(),
        ));

        return Command::SUCCESS;
    }
}
