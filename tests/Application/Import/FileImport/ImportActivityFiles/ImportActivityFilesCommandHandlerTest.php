<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\FileImport\ImportActivityFiles;

use App\Application\Import\FailedFileImports;
use App\Application\Import\FileImport\ImportActivityFiles\ImportActivityFiles;
use App\Application\Import\FileImport\ImportActivityFiles\ImportActivityFilesCommandHandler;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\AnalyzeRouteGeography;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\ApplyAutomationRules;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\DetermineActivityWeather;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\ImportActivityFileStep;
use App\Application\Import\FileImport\ImportActivityFiles\Pipeline\ParseActivityFile;
use App\Application\Import\ImportedActivities;
use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\Lap\ActivityLapRepository;
use App\Domain\Activity\Scan\ActivityScanRepository;
use App\Domain\Activity\Scan\ActivityScanType;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\ActivityStreamRepository;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Import\FileImportStatus;
use App\Domain\Import\Lock\ImportDataLock;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\CacheableRenderer;
use App\Infrastructure\Cache\Render\RenderCache;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\Process\SymfonyProcessFactory;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\CompressedString;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Cache\RenderStub;
use App\Tests\SpyOutput;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;

class ImportActivityFilesCommandHandlerTest extends ContainerTestCase
{
    use MatchesSnapshots;

    private ImportActivityFilesCommandHandler $handler;
    private FilesystemOperator $watchStorage;
    private CacheableRenderer $cacheableRenderer;

    public function testHandleImportsActivityFile(): void
    {
        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $importedActivities = ImportedActivities::empty();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: $importedActivities,
            failedFileImports: new FailedFileImports(),
        ));

        $fileImports = $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative();
        $this->assertCount(1, $fileImports);
        $fileImport = $fileImports[0];
        $this->assertSame(FileImportStatus::SUCCESS->value, $fileImport['status']);
        $this->assertSame('ride.tcx', $fileImport['originalFilename']);
        $this->assertSame($this->fixture('activity.tcx'), CompressedString::fromCompressed($fileImport['fileContents'])->uncompress());

        $this->assertNotNull($fileImport['activityId']);
        $activityId = ActivityId::fromString($fileImport['activityId']);
        $activity = $this->getContainer()->get(ActivityRepository::class)->find($activityId);

        $this->assertSame(ImportSource::TCX_FILE, $activity->getImportSource());
        $this->assertSame('Night Ride', $activity->getName());
        $this->assertEquals([$activityId], array_map(static fn (Activity $importedActivity): ActivityId => $importedActivity->getId(), $importedActivities->toArray()));
        $this->assertSame('Garmin Edge 530', $activity->getDeviceName());
        $this->assertNotNull($activity->getStartingCoordinate());
        $this->assertNotNull($activity->getEncodedPolyline());

        $this->assertCount(1, $this->getContainer()->get(ActivityLapRepository::class)->findBy($activityId));

        $streams = $this->getContainer()->get(ActivityStreamRepository::class)->findByActivityId($activityId);
        $this->assertNotNull($streams->filterOnType(StreamType::HEART_RATE));
        $this->assertNotNull($streams->filterOnType(StreamType::LAT_LNG));
        $this->assertTrue($this->getContainer()->get(ActivityScanRepository::class)->isScanned(
            activityId: $activityId,
            type: ActivityScanType::STREAMS,
        ));

        $this->assertSame(
            implode("\n", [
                'Importing activity files...',
                '  => [1/1] Imported "ride.tcx" as activity "Night Ride - 08-09-2021"',
                '  => Imported 1, skipped 0, failed 0 activity file(s)',
            ]),
            (string) $output,
        );
    }

    public function testHandleImportsFileWithUppercaseExtension(): void
    {
        $this->watchStorage->write('watch/Ride_2026-07-02.TCX', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $fileImports = $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative();
        $this->assertCount(1, $fileImports);
        $this->assertSame(FileImportStatus::SUCCESS->value, $fileImports[0]['status']);
        $this->assertFalse(
            $this->watchStorage->fileExists('watch/Ride_2026-07-02.TCX'),
            'File with uppercase extension should be deleted after import',
        );
    }

    public function testHandleSkipsAlreadyImportedFile(): void
    {
        $bytes = $this->fixture('activity.tcx');

        $this->watchStorage->write('watch/ride1.tcx', $bytes);
        $this->watchStorage->write('watch/ride2.tcx', $bytes);
        $this->watchStorage->write('watch/ride3.tcx', $bytes);

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $this->assertCount(3, $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative());
        $this->assertEquals(
            [FileImportStatus::SUCCESS, FileImportStatus::SKIPPED,  FileImportStatus::SKIPPED],
            array_map(
                static fn (array $file): FileImportStatus => FileImportStatus::from($file['status']),
                $this->getConnection()
                    ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
                    ->fetchAllAssociative()
            )
        );
        $this->assertSame(
            implode("\n", [
                'Importing activity files...',
                '  => [1/3] Imported "ride1.tcx" as activity "Night Ride - 08-09-2021"',
                '  => [2/3] Skipping "ride2.tcx", activity was already imported',
                '  => [3/3] Skipping "ride3.tcx", activity was already imported',
                '  => Imported 1, skipped 2, failed 0 activity file(s)',
            ]),
            (string) $output,
        );
    }

    public function testHandleImportsGpxFileAndSkipsDuplicate(): void
    {
        $bytes = $this->fixture('activity.gpx');

        $this->watchStorage->write('watch/run1.gpx', $bytes);
        $this->watchStorage->write('watch/run2.gpx', $bytes);

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $fileImports = $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative();
        $this->assertCount(2, $fileImports);
        $this->assertSame(FileImportStatus::SUCCESS->value, $fileImports[0]['status']);
        $this->assertSame(ImportSource::GPX_FILE->value, $fileImports[0]['source']);
        $this->assertSame(FileImportStatus::SKIPPED->value, $fileImports[1]['status']);
        $this->assertSame(ImportSource::GPX_FILE->value, $fileImports[1]['source']);
    }

    #[DataProvider('provideUnsupportedFilenames')]
    public function testHandleSkipsUnsupportedFileType(string $filename): void
    {
        $this->watchStorage->write('watch/'.$filename, 'just some text');

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $this->assertCount(0, $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative());
        $this->assertSame(
            implode("\n", [
                'Importing activity files...',
                sprintf('  => [1/1] Skipping "%s", unsupported file type', $filename),
                '  => Imported 0, skipped 1, failed 0 activity file(s)',
            ]),
            (string) $output,
        );
        $this->assertTrue($this->watchStorage->fileExists('watch/'.$filename));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsupportedFilenames(): iterable
    {
        yield 'an unsupported extension' => ['notes.txt'];
        yield 'no extension' => ['notes'];
    }

    public function testHandleSplitsMultiSportFitFileIntoOneActivityPerLeg(): void
    {
        $this->watchStorage->write('watch/race.fit', $this->fixture('activity-multisport.fit'));

        $output = new SpyOutput();
        $importedActivities = ImportedActivities::empty();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: $importedActivities,
            failedFileImports: new FailedFileImports(),
        ));

        $activities = $importedActivities->toArray();
        usort($activities, static fn (Activity $a, Activity $b): int => $a->getStartDate() <=> $b->getStartDate());
        $this->assertSame(
            [
                [SportType::OPEN_WATER_SWIM, '2024-06-01 10:00:00'],
                [SportType::RIDE, '2024-06-01 10:01:22'],
                [SportType::RUN, '2024-06-01 10:03:09'],
            ],
            array_map(
                static fn (Activity $activity): array => [$activity->getSportType(), $activity->getStartDate()->format('Y-m-d H:i:s')],
                $activities,
            ),
        );

        $decodedLegs = [];
        foreach ($this->getConnection()->executeQuery('SELECT originalFilename, fileContents FROM FileImport ORDER BY originalFilename ASC')->fetchAllKeyValue() as $filename => $fileContents) {
            $process = new SymfonyProcessFactory()->create(['fit-tool']);
            $process->setInput(CompressedString::fromCompressed($fileContents)->uncompress());
            $process->mustRun();
            $decodedLegs[$filename] = array_map(
                static fn (string $line): array => Json::decode($line),
                array_values(array_filter(explode("\n", $process->getOutput()))),
            );
        }
        $this->assertMatchesJsonSnapshot(Json::encode($decodedLegs));

        $fileImports = $this->getConnection()
            ->executeQuery('SELECT originalFilename, status FROM FileImport ORDER BY originalFilename ASC')
            ->fetchAllKeyValue();
        $this->assertSame(
            [
                'race-1-swimming.fit' => FileImportStatus::SUCCESS->value,
                'race-2-cycling.fit' => FileImportStatus::SUCCESS->value,
                'race-3-running.fit' => FileImportStatus::SUCCESS->value,
            ],
            $fileImports,
        );
        $this->assertFalse($this->watchStorage->fileExists('watch/race.fit'));

        $this->assertStringContainsString('  => Split "race.fit" into 3 activity files', (string) $output);
        foreach (array_keys($fileImports) as $filename) {
            $this->assertStringContainsString(sprintf('Imported "%s" as activity', $filename), (string) $output);
        }

        $this->watchStorage->write('watch/race.fit', $this->fixture('activity-multisport.fit'));

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        foreach (array_keys($fileImports) as $filename) {
            $this->assertStringContainsString(sprintf('Skipping "%s", activity was already imported', $filename), (string) $output);
        }
        $this->assertStringContainsString('Imported 0, skipped 3, failed 0 activity file(s)', (string) $output);
    }

    public function testHandleDoesNotSplitWhenLegFileNamesWouldBeInvalid(): void
    {
        $filename = str_repeat('a', 194).'.fit';
        $this->watchStorage->write('watch/'.$filename, $this->fixture('activity-multisport.fit'));
        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $fileImports = array_column(
            $this->getConnection()->executeQuery('SELECT * FROM FileImport')->fetchAllAssociative(),
            null,
            'originalFilename',
        );
        $this->assertCount(2, $fileImports);
        $this->assertSame(FileImportStatus::FAILED->value, $fileImports[$filename]['status']);
        $this->assertStringContainsString('Multi-sport FIT file', $fileImports[$filename]['errorMessage']);
        $this->assertSame(FileImportStatus::SUCCESS->value, $fileImports['ride.tcx']['status']);
        $this->assertStringNotContainsString('Split "', (string) $output);
    }

    public function testHandleRecordsFailureForCorruptFiles(): void
    {
        $this->watchStorage->write('watch/broken.tcx', 'this is not valid xml');
        $this->watchStorage->write('watch/invalid-date.tcx', $this->fixture('activity-invalid-date.tcx'));
        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $failedFileImports = new FailedFileImports();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: $failedFileImports,
        ));

        $fileImports = array_column(
            $this->getConnection()->executeQuery('SELECT * FROM FileImport')->fetchAllAssociative(),
            null,
            'originalFilename',
        );
        $this->assertCount(3, $fileImports);
        $this->assertCount(2, $failedFileImports);

        $this->assertSame(FileImportStatus::FAILED->value, $fileImports['broken.tcx']['status']);
        $this->assertNull($fileImports['broken.tcx']['activityId']);
        $this->assertSame('this is not valid xml', CompressedString::fromCompressed($fileImports['broken.tcx']['fileContents'])->uncompress());
        $this->assertFalse($this->watchStorage->fileExists('watch/broken.tcx'));

        $this->assertSame(FileImportStatus::FAILED->value, $fileImports['invalid-date.tcx']['status']);
        $this->assertNull($fileImports['invalid-date.tcx']['activityId']);
        $this->assertSame(
            $this->fixture('activity-invalid-date.tcx'),
            CompressedString::fromCompressed($fileImports['invalid-date.tcx']['fileContents'])->uncompress(),
        );
        $this->assertStringContainsString(
            'Failed to parse time string (2026-30-11T04:55:29.000Z)',
            $fileImports['invalid-date.tcx']['errorMessage'],
        );
        $this->assertFalse($this->watchStorage->fileExists('watch/invalid-date.tcx'));

        $this->assertSame(FileImportStatus::SUCCESS->value, $fileImports['ride.tcx']['status']);
        $this->assertFalse($this->watchStorage->fileExists('watch/ride.tcx'));

        $this->assertStringContainsString(
            'Could not import "broken.tcx": "broken.tcx" is not valid TCX XML</error>',
            (string) $output,
        );
        $this->assertStringContainsString(
            'Could not import "invalid-date.tcx": Failed to parse time string (2026-30-11T04:55:29.000Z)',
            (string) $output,
        );
        $this->assertStringContainsString(
            'Imported 1, skipped 0, failed 2 activity file(s)',
            (string) $output,
        );
    }

    public function testHandleWithoutImportDirectoryIsNoOp(): void
    {
        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles(
            output: $output,
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $this->assertCount(0, $this->getConnection()
            ->executeQuery('SELECT * FROM FileImport ORDER BY importedOn ASC')
            ->fetchAllAssociative());
        $this->assertSame(
            implode("\n", [
                'Importing activity files...',
                '  => No "watch" directory found, nothing to import',
            ]),
            (string) $output,
        );
    }

    public function testHandleKeepsRenderedPagesBecauseImportedFilesCarryNoImages(): void
    {
        $cacheability = Cacheability::for('stub', CacheTags::of(RootCacheTag::ACTIVITY_IMAGES));
        $render = new RenderStub();
        $this->cacheableRenderer->render($cacheability, $render(...));

        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));
        $this->handler->handle(new ImportActivityFiles(
            output: new SpyOutput(),
            importedActivities: ImportedActivities::empty(),
            failedFileImports: new FailedFileImports(),
        ));

        $this->cacheableRenderer->render($cacheability, $render(...));
        $this->assertEquals(1, $render->renderCount);
    }

    public function testStepsAreRegisteredInOrder(): void
    {
        /** @var iterable<ImportActivityFileStep> $steps */
        $steps = new \ReflectionProperty(ImportActivityFilesCommandHandler::class, 'steps')->getValue($this->getContainer()->get(ImportActivityFilesCommandHandler::class));

        $stepClasses = [];
        foreach ($steps as $step) {
            $stepClasses[] = $step::class;
        }

        $this->assertSame([
            ParseActivityFile::class,
            AnalyzeRouteGeography::class,
            ApplyAutomationRules::class,
            DetermineActivityWeather::class,
        ], $stepClasses);
    }

    private function fixture(string $name): string
    {
        $projectDir = $this->getContainer()->get(KernelProjectDir::class);
        $contents = file_get_contents($projectDir.'/tests/Domain/Import/FileParser/fixtures/'.$name);
        if (false === $contents) {
            self::fail(sprintf('Could not read fixture "%s"', $name));
        }

        return $contents;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->handler = $this->getContainer()->get(ImportActivityFilesCommandHandler::class);
        $this->watchStorage = $this->getContainer()->get('default.storage');
        $this->cacheableRenderer = $this->getContainer()->get(CacheableRenderer::class);
        $this->getContainer()->get(RenderCache::class)->clear();
        $this->getContainer()->get(ImportDataLock::class)->acquire();
    }

    protected function tearDown(): void
    {
        $this->watchStorage->deleteDirectory('watch');

        parent::tearDown();
    }
}
