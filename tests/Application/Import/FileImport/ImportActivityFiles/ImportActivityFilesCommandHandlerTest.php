<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\FileImport\ImportActivityFiles;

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
use App\Domain\Activity\Stream\ActivityStreamRepository;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Import\FileImportStatus;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\CacheableRenderer;
use App\Infrastructure\Cache\Render\RenderCache;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\Cache\Tag\RootCacheTag;
use App\Infrastructure\Mutex\LockName;
use App\Infrastructure\Mutex\Mutex;
use App\Infrastructure\ValueObject\String\CompressedString;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Cache\RenderStub;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use App\Tests\SpyOutput;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;

class ImportActivityFilesCommandHandlerTest extends ContainerTestCase
{
    private ImportActivityFilesCommandHandler $handler;
    private FilesystemOperator $watchStorage;
    private CacheableRenderer $cacheableRenderer;

    public function testHandleImportsActivityFile(): void
    {
        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $importedActivities = ImportedActivities::empty();
        $this->handler->handle(new ImportActivityFiles($output, $importedActivities));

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
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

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
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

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
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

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
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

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

    public function testHandleRecordsFailureForCorruptFiles(): void
    {
        $this->watchStorage->write('watch/broken.tcx', 'this is not valid xml');
        $this->watchStorage->write('watch/invalid-date.tcx', $this->fixture('activity-invalid-date.tcx'));
        $this->watchStorage->write('watch/ride.tcx', $this->fixture('activity.tcx'));

        $output = new SpyOutput();
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

        $fileImports = array_column(
            $this->getConnection()->executeQuery('SELECT * FROM FileImport')->fetchAllAssociative(),
            null,
            'originalFilename',
        );
        $this->assertCount(3, $fileImports);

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
        $this->handler->handle(new ImportActivityFiles($output, ImportedActivities::empty()));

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
        $this->handler->handle(new ImportActivityFiles(new SpyOutput(), ImportedActivities::empty()));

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
            ApplyAutomationRules::class,
            AnalyzeRouteGeography::class,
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
        new Mutex(
            connection: $this->getConnection(),
            clock: PausedClock::fromString('2023-10-17 16:00:00'),
            lockName: LockName::IMPORT_DATA,
        )->acquireLock('test');
    }

    protected function tearDown(): void
    {
        $this->watchStorage->deleteDirectory('watch');

        parent::tearDown();
    }
}
