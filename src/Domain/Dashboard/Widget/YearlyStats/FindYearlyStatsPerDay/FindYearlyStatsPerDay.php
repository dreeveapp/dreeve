<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget\YearlyStats\FindYearlyStatsPerDay;

use App\Infrastructure\CQRS\Query\Query;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * @implements Query<FindYearlyStatsPerDayResponse>
 */
final readonly class FindYearlyStatsPerDay implements Query
{
    public function __construct(
        private SerializableDateTime $from,
    ) {
    }

    public function getFrom(): SerializableDateTime
    {
        return $this->from;
    }
}
