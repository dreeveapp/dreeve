<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser;

use App\Domain\Import\SupportedFileExtension;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ActivityFileParsers
{
    /**
     * @param iterable<ActivityFileParser> $parsers
     */
    public function __construct(
        #[AutowireIterator('app.activity_file.parser')]
        private iterable $parsers,
    ) {
    }

    public function parse(RawActivityFile $file): ParsedActivityFile
    {
        $extension = $file->getPath()->getExtension();
        foreach ($this->parsers as $parser) {
            if (SupportedFileExtension::tryFrom($extension) === $parser->supportedExtension()) {
                try {
                    return $parser->parse($file);
                } catch (CouldNotParseActivityFile $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    throw new CouldNotParseActivityFile(message: $e->getMessage(), activityFile: $file, previous: $e);
                }
            }
        }

        throw new UnsupportedFileType(sprintf('No parser available for "%s"', $file->getPath()));
    }
}
