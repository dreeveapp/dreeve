<?php

declare(strict_types=1);

namespace App\Infrastructure\Time\ResourceUsage;

use Symfony\Component\Console\Helper\Helper;

final class SystemResourceUsage implements ResourceUsage
{
    private ?float $timeStart = null;
    private ?float $timeStop = null;

    public function startTimer(): void
    {
        $this->timeStart = microtime(true);
        $this->timeStop = null;
    }

    public function stopTimer(): void
    {
        $this->timeStop = microtime(true);
    }

    public function format(): string
    {
        return sprintf(
            'Time: %ss, Memory: %s, Peak Memory: %s',
            $this->getRunTimeInSeconds(),
            Helper::formatMemory(memory_get_usage(true)),
            Helper::formatMemory(memory_get_peak_usage(true))
        );
    }

    public function getRunTimeInSeconds(): float
    {
        return round($this->timeStop - $this->timeStart, 3);
    }
}
