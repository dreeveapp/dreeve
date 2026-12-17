<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Infrastructure\ValueObject\Collection;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * @extends Collection<Week>
 */
final class Weeks extends Collection
{
    public function getItemClassName(): string
    {
        return Week::class;
    }

    public static function create(
        SerializableDateTime $startDate,
        SerializableDateTime $now,
    ): self {
        $start = $startDate->startOfWeek();
        $end = $now->lastDayOfWeek();

        $weeks = [];
        while ($start <= $end) {
            $week = Week::fromDate($start);
            $weeks[$week->getId()] = $week;

            $start = $start->addWeeks(1);
        }

        return Weeks::fromArray(array_values($weeks));
    }
}
