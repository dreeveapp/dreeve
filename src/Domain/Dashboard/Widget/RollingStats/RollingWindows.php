<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget\RollingStats;

use App\Infrastructure\ValueObject\Collection;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * @extends Collection<RollingWindow>
 */
final class RollingWindows extends Collection
{
    public function getItemClassName(): string
    {
        return RollingWindow::class;
    }

    public static function create(
        SerializableDateTime $startDate,
        SerializableDateTime $now,
        int $windowInDays,
    ): self {
        $day = $startDate->startOfDay();
        $lastDay = $now->startOfDay();

        $rollingWindows = [];
        while ($day->isBeforeOrOn($lastDay)) {
            $rollingWindows[] = RollingWindow::endingOn($day, $windowInDays);
            $day = $day->addDays(1);
        }

        return RollingWindows::fromArray($rollingWindows);
    }
}
