<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Infrastructure\ValueObject\Collection;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * @extends Collection<Month>
 */
final class Months extends Collection
{
    public function getItemClassName(): string
    {
        return Month::class;
    }

    public static function create(
        SerializableDateTime $startDate,
        SerializableDateTime $endDate,
    ): self {
        $months = Months::empty();
        $period = new \DatePeriod(
            $startDate->startOfMonth(),
            new \DateInterval('P1M'),
            $endDate->lastDayOfMonth()
        );

        foreach ($period as $date) {
            $months->add(Month::fromDate(SerializableDateTime::fromDateTimeImmutable($date)));
        }

        return $months;
    }

    public static function lastXMonths(int $numberOfMonths, SerializableDateTime $now): self
    {
        return self::create(
            startDate: $now->startOfMonth()->subMonths($numberOfMonths - 1),
            endDate: $now,
        );
    }
}
