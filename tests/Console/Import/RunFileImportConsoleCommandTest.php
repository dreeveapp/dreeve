<?php

declare(strict_types=1);

namespace App\Tests\Console\Import;

use App\Application\AppStatusChecker;
use App\Application\Import\CalculateActivityMetrics\CalculateActivityMetrics;
use App\Application\Import\FileImport\ImportActivityFiles\ImportActivityFiles;
use App\Application\Import\ImportedActivities;
use App\Application\Import\SendImportSuccessfulNotification\SendImportSuccessfulNotification;
use App\Console\Import\RunFileImportConsoleCommand;
use App\Domain\Import\ImportMode;
use App\Domain\Import\Lock\ImportDataLock;
use App\Domain\Import\WatchDirectory;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\FileSystem\PermissionChecker;
use App\Infrastructure\Serialization\Json;
use App\Tests\Console\ConsoleCommandTestCase;
use App\Tests\Infrastructure\CQRS\Command\Bus\SpyCommandBus;
use App\Tests\Infrastructure\FileSystem\SuccessfulPermissionChecker;
use App\Tests\Infrastructure\FileSystem\UnwritablePermissionChecker;
use App\Tests\Infrastructure\Time\ResourceUsage\FixedResourceUsage;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class RunFileImportConsoleCommandTest extends ConsoleCommandTestCase
{
    private RunFileImportConsoleCommand $command;
    private SpyCommandBus $commandBus;
    private FilesystemOperator $watchStorage;

    public function testRunsWhenFilesArePresent(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');

        $command = $this->getCommandInApplication(RunFileImportConsoleCommand::NAME);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['command' => $command->getName()]);

        $dispatchedCommands = $this->commandBus->getDispatchedCommands();
        $this->assertCount(3, $dispatchedCommands);
        $this->assertInstanceOf(ImportActivityFiles::class, $dispatchedCommands[0]);
        $this->assertInstanceOf(CalculateActivityMetrics::class, $dispatchedCommands[1]);
        $this->assertEquals(
            new SendImportSuccessfulNotification(
                importedActivities: ImportedActivities::empty(),
                numberOfFailedFiles: 0,
            ),
            $dispatchedCommands[2],
        );
    }

    public function testNotifiesAboutFailedFileImports(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');

        $dispatchedCommands = [];
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus
            ->expects($this->exactly(3))
            ->method('dispatch')
            ->willReturnCallback(static function (DomainCommand $command) use (&$dispatchedCommands): void {
                if ($command instanceof ImportActivityFiles) {
                    $command->getFailedFileImports()->increment();
                }
                $dispatchedCommands[] = $command;
            });

        $command = $this->buildCommand($commandBus);

        $application = new Application();
        $application->addCommand($command);

        $commandTester = new CommandTester($application->find(RunFileImportConsoleCommand::NAME));
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertEquals(
            new SendImportSuccessfulNotification(
                importedActivities: ImportedActivities::empty(),
                numberOfFailedFiles: 1,
            ),
            $dispatchedCommands[2],
        );
    }

    public function testIgnoresTheLegacyImportAndBuildOptions(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');

        $withoutOptions = $this->runWithOptions([]);
        $withOptions = $this->runWithOptions(['--import' => true, '--build' => true]);

        $this->assertSame($withoutOptions, $withOptions);
    }

    public function testStillCalculatesMetricsWhenThereAreNoFiles(): void
    {
        $command = $this->getCommandInApplication(RunFileImportConsoleCommand::NAME);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertStringContainsString('No files left to process...', $commandTester->getDisplay());

        $dispatchedCommands = $this->commandBus->getDispatchedCommands();
        $this->assertCount(1, $dispatchedCommands);
        $this->assertInstanceOf(CalculateActivityMetrics::class, $dispatchedCommands[0]);
    }

    public function testPostponesWhenImportDataLockIsAlreadyAcquired(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');
        $this->getConnection()->executeStatement(
            'INSERT INTO LockKey (keyId, keyToken, keyExpiration) VALUES (:keyId, :keyToken, :keyExpiration)',
            ['keyId' => 'import_data', 'keyToken' => 'otherToken', 'keyExpiration' => 4102444800]
        );

        $command = $this->getCommandInApplication(RunFileImportConsoleCommand::NAME);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertEmpty($this->commandBus->getDispatchedCommands());
        $this->assertStringContainsString(
            'Postponing file import, another process is importing data.',
            $commandTester->getDisplay(),
        );
    }

    public function testReturnsEarlyWhenImportModeIsStrava(): void
    {
        $command = $this->buildCommand(new SpyCommandBus(), importMode: ImportMode::STRAVA_API);

        $application = new Application();
        $application->addCommand($command);

        $commandTester = new CommandTester($application->find(RunFileImportConsoleCommand::NAME));
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertStringContainsString('Cannot import files. IMPORT_MODE=stravaApi', $commandTester->getDisplay());
    }

    public function testShowsErrorAndReleasesLockWhenWriteAccessFails(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');

        $command = $this->buildCommand(
            $commandBus = new SpyCommandBus(),
            permissionChecker: new UnwritablePermissionChecker(),
        );

        $application = new Application();
        $application->addCommand($command);

        $commandTester = new CommandTester($application->find(RunFileImportConsoleCommand::NAME));
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertStringContainsString(
            'Make sure the container has write permissions to "storage/database" and "storage/files" on the host system',
            $commandTester->getDisplay(),
        );
        $this->assertEmpty($commandBus->getDispatchedCommands());

        $row = $this->getConnection()->fetchOne(
            'SELECT keyToken FROM LockKey WHERE keyId = :keyId',
            ['keyId' => 'import_data']
        );
        $this->assertFalse($row, 'Expected the import data lock to be released');
    }

    public function testLogsReleasesLockAndRethrowsWhenImportFails(): void
    {
        $this->watchStorage->write('watch/ride.fit', 'raw-fit-bytes');

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects($this->once())->method('dispatch')->willThrowException(new \RuntimeException('OH NO ERROR'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('OH NO ERROR');

        $command = $this->buildCommand($commandBus, logger: $logger);

        $application = new Application();
        $application->addCommand($command);

        $commandTester = new CommandTester($application->find(RunFileImportConsoleCommand::NAME));

        $thrown = null;
        try {
            $commandTester->execute(['command' => $command->getName()]);
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertSame('OH NO ERROR', $thrown?->getMessage());
        $row = $this->getConnection()->fetchOne(
            'SELECT keyToken FROM LockKey WHERE keyId = :keyId',
            ['keyId' => 'import_data']
        );
        $this->assertFalse($row, 'Expected the import data lock to be released');
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->watchStorage = $this->getContainer()->get('default.storage');
        $this->watchStorage->deleteDirectory('watch');

        $this->command = $this->buildCommand($this->commandBus = new SpyCommandBus());
    }

    /**
     * @param array<string, bool> $options
     */
    private function runWithOptions(array $options): string
    {
        $command = $this->buildCommand($commandBus = new SpyCommandBus());

        $application = new Application();
        $application->addCommand($command);

        $commandTester = new CommandTester($application->find(RunFileImportConsoleCommand::NAME));
        $commandTester->execute(['command' => $command->getName(), ...$options]);

        return Json::encode($commandBus->getDispatchedCommands());
    }

    private function buildCommand(
        CommandBus $commandBus,
        PermissionChecker $permissionChecker = new SuccessfulPermissionChecker(),
        ImportMode $importMode = ImportMode::FILES,
        LoggerInterface $logger = new NullLogger(),
    ): RunFileImportConsoleCommand {
        return new RunFileImportConsoleCommand(
            commandBus: $commandBus,
            appStatusChecker: new AppStatusChecker($permissionChecker),
            watchDirectory: $this->getContainer()->get(WatchDirectory::class),
            resourceUsage: new FixedResourceUsage(),
            importDataLock: $this->getContainer()->get(ImportDataLock::class),
            logger: $logger,
            importMode: $importMode,
        );
    }

    protected function getConsoleCommand(): Command
    {
        return $this->command;
    }
}
