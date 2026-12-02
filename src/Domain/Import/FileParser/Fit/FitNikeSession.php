<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Fit;

final readonly class FitNikeSession
{
    private const float KM_PER_HOUR_FACTOR = 3.6;
    private const float STEPS_PER_STRIDE = 2.0;
    private const float TOLERANCE = 0.1;
    private const array SPEED_FIELDS = ['avg_speed', 'enhanced_avg_speed', 'max_speed', 'enhanced_max_speed'];
    private const array CADENCE_FIELDS = ['avg_cadence', 'max_cadence'];

    /**
     * @param array<string, mixed> $fields
     */
    private function __construct(
        private array $fields,
    ) {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function fromMessage(array $fields): self
    {
        $totalTimerTime = is_numeric($fields['total_timer_time'] ?? null) ? (float) $fields['total_timer_time'] : 0.0;
        if ($totalTimerTime <= 0.0) {
            return new self($fields);
        }

        $averageSpeed = $fields['enhanced_avg_speed'] ?? $fields['avg_speed'] ?? null;
        if (is_numeric($averageSpeed) && is_numeric($fields['total_distance'] ?? null)
            && self::isMultipleOf(
                value: (float) $averageSpeed,
                reference: (float) $fields['total_distance'] / $totalTimerTime,
                factor: self::KM_PER_HOUR_FACTOR,
            )) {
            foreach (self::SPEED_FIELDS as $field) {
                if (is_numeric($fields[$field] ?? null)) {
                    $fields[$field] = (float) $fields[$field] / self::KM_PER_HOUR_FACTOR;
                }
            }
        }

        if (is_numeric($fields['avg_cadence'] ?? null) && is_numeric($fields['total_cycles'] ?? null)
            && self::isMultipleOf(
                value: (float) $fields['avg_cadence'],
                reference: (float) $fields['total_cycles'] / ($totalTimerTime / 60),
                factor: self::STEPS_PER_STRIDE,
            )) {
            foreach (self::CADENCE_FIELDS as $field) {
                if (is_numeric($fields[$field] ?? null)) {
                    $fields[$field] = (float) $fields[$field] / self::STEPS_PER_STRIDE;
                }
            }
        }

        return new self($fields);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->fields;
    }

    private static function isMultipleOf(float $value, float $reference, float $factor): bool
    {
        if ($reference <= 0.0) {
            return false;
        }

        return abs($value / $reference - $factor) <= $factor * self::TOLERANCE;
    }
}
