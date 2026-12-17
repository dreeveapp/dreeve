<?php

declare(strict_types=1);

namespace App\Infrastructure\ValueObject\Time;

use App\Domain\Calendar\Months;

final readonly class Year implements \Stringable
{
    private function __construct(
        private int $year,
    ) {
    }

    public static function fromDate(SerializableDateTime $date): self
    {
        return new self(
            year: (int) $date->format('Y'),
        );
    }

    public static function fromInt(int $year): self
    {
        return new self(
            year: $year,
        );
    }

    public function __toString(): string
    {
        return (string) $this->year;
    }

    public function toInt(): int
    {
        return $this->year;
    }

    public function getRange(): DateRange
    {
        return DateRange::fromDates(
            from: $this->getFrom(),
            till: $this->getTo(),
        );
    }

    public function getMonths(): Months
    {
        return Months::create(
            startDate: $this->getFrom(),
            endDate: $this->getTo(),
        );
    }

    public function getFrom(): SerializableDateTime
    {
        return SerializableDateTime::fromString(sprintf('%d-01-01', $this->year));
    }

    public function getTo(): SerializableDateTime
    {
        return $this->getFrom()->lastDayOfYear();
    }
}
