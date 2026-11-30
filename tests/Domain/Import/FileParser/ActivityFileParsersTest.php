<?php

declare(strict_types=1);

namespace App\Tests\Domain\Import\FileParser;

use App\Domain\Import\FileParser\ActivityFileParser;
use App\Domain\Import\FileParser\ActivityFileParsers;
use App\Domain\Import\FileParser\CouldNotParseActivityFile;
use App\Domain\Import\FileParser\ParsedActivityFile;
use App\Domain\Import\FileParser\RawActivityFile;
use App\Domain\Import\FileParser\UnsupportedFileType;
use App\Domain\Import\SupportedFileExtension;
use App\Infrastructure\ValueObject\String\Path;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActivityFileParsersTest extends TestCase
{
    private ActivityFileParsers $registry;

    public function testParseRoutesToFitParserCaseInsensitive(): void
    {
        $rawActivityFile = RawActivityFile::from(Path::fromString('/import/activity.FIT'), '');

        $this->expectExceptionObject(new CouldNotParseActivityFile('parsed-by-fit', $rawActivityFile));
        $this->registry->parse($rawActivityFile);
    }

    public function testParseRoutesToTcxParser(): void
    {
        $rawActivityFile = RawActivityFile::from(Path::fromString('/import/sub/dir/ride.tcx'), '');

        $this->expectExceptionObject(new CouldNotParseActivityFile('parsed-by-tcx', $rawActivityFile));
        $this->registry->parse($rawActivityFile);
    }

    public function testParseRoutesToGpxParser(): void
    {
        $rawActivityFile = RawActivityFile::from(Path::fromString('/import/sub/dir/ride.gpx'), '');

        $this->expectExceptionObject(new CouldNotParseActivityFile('parsed-by-gpx', $rawActivityFile));
        $this->registry->parse($rawActivityFile);
    }

    #[DataProvider('provideUnsupportedPaths')]
    public function testParseWithUnsupportedFileTypeThrows(string $path): void
    {
        $this->expectExceptionObject(new UnsupportedFileType(sprintf('No parser available for "%s"', $path)));
        $this->registry->parse(RawActivityFile::from(Path::fromString($path), ''));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsupportedPaths(): iterable
    {
        yield 'an unsupported extension' => ['/import/activity.lol'];
        yield 'no extension' => ['/import/activity'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->registry = new ActivityFileParsers([
            $this->createParser(SupportedFileExtension::FIT),
            $this->createParser(SupportedFileExtension::TCX),
            $this->createParser(SupportedFileExtension::GPX),
        ]);
    }

    private function createParser(SupportedFileExtension $extension): ActivityFileParser
    {
        return new readonly class($extension) implements ActivityFileParser {
            public function __construct(private SupportedFileExtension $extension)
            {
            }

            public function supportedExtension(): SupportedFileExtension
            {
                return $this->extension;
            }

            public function parse(RawActivityFile $file): ParsedActivityFile
            {
                throw new \LogicException('parsed-by-'.$this->extension->value);
            }
        };
    }
}
