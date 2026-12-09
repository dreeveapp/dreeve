<?php

declare(strict_types=1);

namespace App\Domain\Strava\RateLimit;

final readonly class StravaRateLimits
{
    private function __construct(
        private int $fifteenMinRateUsage,
        private int $fifteenMinRateLimit,
        private int $fifteenMinReadRateUsage,
        private int $fifteenMinReadRateLimit,
        private int $dailyRateUsage,
        private int $dailyRateLimit,
        private int $dailyReadRateUsage,
        private int $dailyReadRateLimit,
    ) {
    }

    /**
     * @param array<string, list<string>> $headers
     */
    public static function fromHeaders(array $headers): ?self
    {
        if (!isset($headers['x-ratelimit-limit'][0])) {
            return null;
        }
        [$fifteenMinRateLimit, $dailyRateLimit] = explode(',', $headers['x-ratelimit-limit'][0]);
        [$fifteenMinRateUsage, $dailyRateUsage] = explode(',', $headers['x-ratelimit-usage'][0] ?? '');
        [$fifteenMinReadRateLimit, $dailyReadRateLimit] = explode(',', $headers['x-readratelimit-limit'][0] ?? '');
        [$fifteenMinReadRateUsage, $dailyReadRateUsage] = explode(',', $headers['x-readratelimit-usage'][0] ?? '');

        return new self(
            fifteenMinRateUsage: (int) $fifteenMinRateUsage,
            fifteenMinRateLimit: (int) $fifteenMinRateLimit,
            fifteenMinReadRateUsage: (int) $fifteenMinReadRateUsage,
            fifteenMinReadRateLimit: (int) $fifteenMinReadRateLimit,
            dailyRateUsage: (int) $dailyRateUsage,
            dailyRateLimit: (int) $dailyRateLimit,
            dailyReadRateUsage: (int) $dailyReadRateUsage,
            dailyReadRateLimit: (int) $dailyReadRateLimit
        );
    }

    public function getFifteenMinRateUsage(): int
    {
        return $this->fifteenMinRateUsage;
    }

    public function getFifteenMinRateLimit(): int
    {
        return $this->fifteenMinRateLimit;
    }

    public function getFifteenMinReadRateUsage(): int
    {
        return $this->fifteenMinReadRateUsage;
    }

    public function getFifteenMinReadRateLimit(): int
    {
        return $this->fifteenMinReadRateLimit;
    }

    public function getDailyRateUsage(): int
    {
        return $this->dailyRateUsage;
    }

    public function getDailyRateLimit(): int
    {
        return $this->dailyRateLimit;
    }

    public function getDailyReadRateUsage(): int
    {
        return $this->dailyReadRateUsage;
    }

    public function getDailyReadRateLimit(): int
    {
        return $this->dailyReadRateLimit;
    }

    public function fifteenMinReadRateLimitHasBeenReached(): bool
    {
        // Consider the limit reached when only 1 request is remaining to avoid hitting the actual limit.
        return $this->getFifteenMinReadRateUsage() >= ($this->getFifteenMinReadRateLimit() - 1);
    }

    public function dailyReadRateLimitHasBeenReached(): bool
    {
        // Consider the limit reached when only 1 request is remaining to avoid hitting the actual limit.
        return $this->getDailyReadRateUsage() >= ($this->getDailyReadRateLimit() - 1);
    }
}
