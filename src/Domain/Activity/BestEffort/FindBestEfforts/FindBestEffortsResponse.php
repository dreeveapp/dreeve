<?php

declare(strict_types=1);

namespace App\Domain\Activity\BestEffort\FindBestEfforts;

use App\Domain\Activity\BestEffort\ActivityBestEfforts;
use App\Infrastructure\CQRS\Query\Response;

final readonly class FindBestEffortsResponse implements Response
{
    public function __construct(
        private ActivityBestEfforts $bestEfforts,
    ) {
    }

    public function getBestEfforts(): ActivityBestEfforts
    {
        return $this->bestEfforts;
    }
}
