<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser;

use App\Infrastructure\Process\ProcessFactory;
use App\Infrastructure\Serialization\Json;

final readonly class FitFileSplitter
{
    public function __construct(
        private ProcessFactory $processFactory,
    ) {
    }

    /**
     * @return list<array{sport: string, contents: string}>
     */
    public function split(string $contents): array
    {
        $process = $this->processFactory->create(['fit-tool', 'split']);
        $process->setInput($contents);
        $process->run();

        if (!$process->isSuccessful()) {
            return [];
        }

        $legs = [];
        foreach (array_filter(explode("\n", $process->getOutput())) as $line) {
            /** @var array{sport: string, fit: string} $leg */
            $leg = Json::decode($line);
            $legs[] = [
                'sport' => $leg['sport'],
                'contents' => (string) base64_decode($leg['fit'], true),
            ];
        }

        return $legs;
    }
}
