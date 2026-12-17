<?php

declare(strict_types=1);

namespace App\Infrastructure\ValueObject\Time;

use Carbon\Carbon;
use Time\Duration;

class SerializableDateTime extends \DateTimeImmutable implements \JsonSerializable, \Stringable
{
    public static function fromDateTimeImmutable(\DateTimeImmutable $date): self
    {
        return self::fromString($date->format('Y-m-d H:i:s'));
    }

    /**
     * @throws \DateMalformedStringException
     */
    public static function fromString(string $string, ?\DateTimeZone $timezone = null): self
    {
        return new self($string, $timezone);
    }

    public static function fromTimestamp(int $unixTimestamp, ?\DateTimeZone $timezone = null): self
    {
        return self::fromString('now', $timezone)->setTimestamp($unixTimestamp);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function createFromFormat(string $format, string $datetime, ?\DateTimeZone $timezone = null): self
    {
        $parsed = parent::createFromFormat($format, $datetime, $timezone);

        if (!$parsed instanceof \DateTimeImmutable || false !== \DateTimeImmutable::getLastErrors()) {
            throw new \InvalidArgumentException(sprintf('Invalid date format %s for %s', $format, $datetime));
        }

        return self::fromString(
            $parsed->format('Y-m-d H:i:s'),
        );
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function fromLocalDateTimeString(string $value): self
    {
        $value = trim($value);

        return self::createFromFormat(19 === strlen($value) ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i', $value);
    }

    public static function some(): self
    {
        return self::fromString('2025-01-01 00:00:00');
    }

    public function __toString(): string
    {
        return $this->iso();
    }

    public function jsonSerialize(): string
    {
        return $this->iso();
    }

    public function iso(): string
    {
        return $this->format('Y-m-d H:i:s');
    }

    public function translatedFormat(string $format): string
    {
        return new Carbon($this)->translatedFormat($format);
    }

    public function toUtc(): self
    {
        return $this->toTimezone(SerializableTimezone::UTC());
    }

    public function toTimezone(SerializableTimezone $timezone): self
    {
        return $this->setTimezone($timezone);
    }

    public function addDays(int $amount): self
    {
        return $this->modify(sprintf('%+d days', $amount));
    }

    public function subDays(int $amount): self
    {
        return $this->modify(sprintf('%+d days', -$amount));
    }

    public function addWeeks(int $amount): self
    {
        return $this->modify(sprintf('%+d weeks', $amount));
    }

    public function subWeeks(int $amount): self
    {
        return $this->modify(sprintf('%+d weeks', -$amount));
    }

    public function addMonths(int $amount): self
    {
        return $this->modify(sprintf('%+d months', $amount));
    }

    public function subMonths(int $amount): self
    {
        return $this->modify(sprintf('%+d months', -$amount));
    }

    public function subYears(int $amount): self
    {
        return $this->modify(sprintf('%+d years', -$amount));
    }

    public function addSeconds(int $amount): self
    {
        return $this->modify(sprintf('%+d seconds', $amount));
    }

    public function subHours(int $amount): self
    {
        return $this->modify(sprintf('%+d hours', -$amount));
    }

    public function startOfDay(): self
    {
        return $this->setTime(0, 0, 0);
    }

    public function endOfDay(): self
    {
        return $this->setTime(23, 59, 59);
    }

    public function startOfWeek(): self
    {
        return $this->modify('monday this week')->startOfDay();
    }

    public function startOfMonth(): self
    {
        return $this->modify('first day of this month')->startOfDay();
    }

    public function startOfYear(): self
    {
        return $this->setDate($this->getYear(), 1, 1)->startOfDay();
    }

    public function lastDayOfWeek(): self
    {
        return $this->modify('sunday this week')->startOfDay();
    }

    public function lastDayOfMonth(): self
    {
        return $this->modify('last day of this month')->startOfDay();
    }

    public function lastDayOfYear(): self
    {
        return $this->setDate($this->getYear(), 12, 31)->startOfDay();
    }

    public function getDurationUntilMidnight(): Duration
    {
        return Duration::fromSeconds($this->startOfDay()->addDays(1)->getTimestamp() - $this->getTimestamp());
    }

    public function getHourWithoutLeadingZero(): int
    {
        return (int) $this->format('G');
    }

    public function getMinutesWithoutLeadingZero(): int
    {
        return intval($this->format('i'));
    }

    public function getMonthWithoutLeadingZero(): int
    {
        return intval($this->format('n'));
    }

    public function getYear(): int
    {
        return (int) $this->format('Y');
    }

    public function getDayOfTheWeek(): int
    {
        return (int) $this->format('N');
    }

    public function getDayOfTheMonth(): int
    {
        return (int) $this->format('j');
    }

    public function isAfterOrOn(SerializableDateTime $that): bool
    {
        return $this >= $that;
    }

    public function isBeforeOrOn(SerializableDateTime $that): bool
    {
        return $this <= $that;
    }

    public function isBefore(SerializableDateTime $that): bool
    {
        return $this < $that;
    }

    public function isAfter(SerializableDateTime $that): bool
    {
        return $this > $that;
    }
}
