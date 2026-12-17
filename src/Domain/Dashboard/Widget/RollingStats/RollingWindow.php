<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget\RollingStats;

use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class RollingWindow
{
    private function __construct(
        private SerializableDateTime $from,
        private SerializableDateTime $to,
    ) {
    }

    public static function endingOn(SerializableDateTime $day, int $windowInDays): self
    {
        $to = $day->startOfDay();

        return new self(
            from: $to->subDays($windowInDays - 1),
            to: $to,
        );
    }

    public function getLabel(): string
    {
        return $this->to->translatedFormat('M d');
    }

    public function getFrom(): SerializableDateTime
    {
        return $this->from;
    }

    public function getTo(): SerializableDateTime
    {
        return $this->to;
    }
}
