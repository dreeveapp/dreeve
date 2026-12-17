<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\ValueObject\Time;

use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SerializableDateTimeTest extends TestCase
{
    #[DataProvider('provideInvalidDates')]
    public function testCreateFromFormatItShouldThrowOnInvalidDate(string $date): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(sprintf('Invalid date format !Y-m-d for %s', $date)));

        SerializableDateTime::createFromFormat('!Y-m-d', $date);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidDates(): iterable
    {
        yield 'non existing day' => ['2026-02-29'];
        yield 'out of range month and day' => ['2026-13-45'];
        yield 'other format' => ['08-09-2026'];
        yield 'relative date' => ['now'];
        yield 'trailing time' => ['2026-09-08 10:00:00'];
        yield 'empty' => [''];
    }

    public function testGetDurationUntilMidnight(): void
    {
        $this->assertEquals(
            5258,
            SerializableDateTime::fromString('2023-10-05 22:32:22')->getDurationUntilMidnight()->seconds
        );
        $this->assertEquals(
            86400,
            SerializableDateTime::fromString('2023-10-05 00:00:00')->getDurationUntilMidnight()->seconds
        );
        $this->assertEquals(
            1,
            SerializableDateTime::fromString('2023-10-05 23:59:59')->getDurationUntilMidnight()->seconds
        );
    }

    public function testNamedDateHelpers(): void
    {
        $sunday = SerializableDateTime::fromString('2026-12-13 15:45:10.123456');

        $this->assertSame('2026-12-07 00:00:00', $sunday->startOfWeek()->iso());
        $this->assertSame('2026-12-13 00:00:00', $sunday->lastDayOfWeek()->iso());
        $this->assertSame('2026-12-31 00:00:00', $sunday->lastDayOfMonth()->iso());
        $this->assertSame('2026-12-31 00:00:00', $sunday->lastDayOfYear()->iso());
        $this->assertSame('2026-12-13 23:59:59.000000', $sunday->endOfDay()->format('Y-m-d H:i:s.u'));
        $this->assertSame('2026-12-10 15:45:10', $sunday->addDays(-3)->iso());
        $this->assertSame('2026-11-29 15:45:10', $sunday->subWeeks(2)->iso());

        $leapDay = SerializableDateTime::fromString('2024-02-29 12:00:00');
        $this->assertSame('2024-02-29 00:00:00', $leapDay->lastDayOfMonth()->iso());
        $this->assertSame('2024-02-01 00:00:00', $leapDay->startOfMonth()->iso());

        $endOfMonth = SerializableDateTime::fromString('2023-10-31 16:15:04');
        $this->assertSame('2023-09-01 00:00:00', $endOfMonth->startOfMonth()->subMonths(1)->iso());
        $this->assertSame('2023-12-01 16:15:04', $endOfMonth->addMonths(1)->iso());
    }

    public function testFromTimeStamp(): void
    {
        $this->assertEquals(
            new \DateTimeImmutable('2023-10-05 18:56:31'),
            SerializableDateTime::fromTimestamp(1696532191)
        );
    }

    public function testSerialize(): void
    {
        $date = SerializableDateTime::fromString('2023-10-05 10:22:22');
        $this->assertEquals(
            Json::encode($date),
            Json::encode((string) $date),
        );
    }

    public function testToUtc(): void
    {
        $utc = SerializableDateTime::fromString('2023-10-05 10:22:22', new \DateTimeZone('Europe/Brussels'))->toUtc();

        $this->assertSame('UTC', $utc->getTimezone()->getName());
        $this->assertSame('2023-10-05 08:22:22', $utc->iso());
    }

    public function testComparisons(): void
    {
        $earlier = SerializableDateTime::fromString('2023-10-05 10:00:00');
        $later = SerializableDateTime::fromString('2023-10-05 11:00:00');

        $this->assertTrue($earlier->isBefore($later));
        $this->assertFalse($later->isBefore($earlier));
        $this->assertFalse($earlier->isBefore($earlier));

        $this->assertTrue($later->isAfter($earlier));
        $this->assertFalse($earlier->isAfter($later));
        $this->assertFalse($earlier->isAfter($earlier));

        $this->assertTrue($earlier->isBeforeOrOn($later));
        $this->assertTrue($earlier->isBeforeOrOn($earlier));
        $this->assertFalse($later->isBeforeOrOn($earlier));

        $this->assertTrue($later->isAfterOrOn($earlier));
        $this->assertTrue($later->isAfterOrOn($later));
        $this->assertFalse($earlier->isAfterOrOn($later));
    }
}
