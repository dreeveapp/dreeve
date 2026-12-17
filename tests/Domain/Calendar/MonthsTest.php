<?php

declare(strict_types=1);

namespace App\Tests\Domain\Calendar;

use App\Domain\Calendar\Month;
use App\Domain\Calendar\Months;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use PHPUnit\Framework\TestCase;

class MonthsTest extends TestCase
{
    public function testLastXMonths(): void
    {
        $now = SerializableDateTime::fromString('2023-10-31 16:15:04');

        $this->assertEquals(
            ['2022-11', '2022-12', '2023-01', '2023-02', '2023-03', '2023-04', '2023-05', '2023-06', '2023-07', '2023-08', '2023-09', '2023-10'],
            Months::lastXMonths(12, $now)->map(fn (Month $month): string => $month->getId()),
        );
        $this->assertEquals(
            ['2023-10'],
            Months::lastXMonths(1, $now)->map(fn (Month $month): string => $month->getId()),
        );
    }

    public function testCreate(): void
    {
        $this->assertEquals(
            ['2024-02'],
            Months::create(
                startDate: SerializableDateTime::fromString('2024-02-29 23:59:59'),
                endDate: SerializableDateTime::fromString('2024-02-29 23:59:59'),
            )->map(fn (Month $month): string => $month->getId()),
        );
        $this->assertEquals(
            ['2023-11', '2023-12', '2024-01', '2024-02'],
            Months::create(
                startDate: SerializableDateTime::fromString('2023-11-30 12:00:00'),
                endDate: SerializableDateTime::fromString('2024-02-01 00:00:00'),
            )->map(fn (Month $month): string => $month->getId()),
        );
    }
}
