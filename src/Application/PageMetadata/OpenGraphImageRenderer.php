<?php

declare(strict_types=1);

namespace App\Application\PageMetadata;

use App\Infrastructure\Process\ProcessFactory;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\KernelProjectDir;

final readonly class OpenGraphImageRenderer
{
    public function __construct(
        private ProcessFactory $processFactory,
        private KernelProjectDir $kernelProjectDir,
    ) {
    }

    public function render(OpenGraphCard $card): string
    {
        $process = $this->processFactory->create(['php', $this->kernelProjectDir.'/bin/render-og-image']);
        $process->setInput(Json::encode($card->toArray()));
        $process->setTimeout(10);
        $process->mustRun();

        return $process->getOutput();
    }
}
