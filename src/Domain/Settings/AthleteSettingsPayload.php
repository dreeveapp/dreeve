<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Athlete\InvalidHeartRateFormula;
use App\Infrastructure\Serialization\Input;

final readonly class AthleteSettingsPayload
{
    private const string DATE_RANGE_BASED = 'dateRangeBased';
    private const string FIXED = 'fixed';

    /**
     * @param array<string, mixed> $athlete
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $athlete): array
    {
        $input = Input::from($athlete);

        if (self::DATE_RANGE_BASED === $input->string('maxHeartRateFormula')) {
            $athlete['maxHeartRateFormula'] = self::toDateRanges(
                input: $input,
                key: 'maxHeartRateFormulaRanges',
                label: 'max heart rate formula',
            );
        }

        $restingHeartRateFormula = $input->string('restingHeartRateFormula');
        if (self::DATE_RANGE_BASED === $restingHeartRateFormula) {
            $athlete['restingHeartRateFormula'] = self::toDateRanges(
                input: $input,
                key: 'restingHeartRateFormulaRanges',
                label: 'resting heart rate formula',
            );
        } elseif (self::FIXED === $restingHeartRateFormula) {
            $athlete['restingHeartRateFormula'] = self::toHeartRate(
                value: $input->int('restingHeartRateFormulaFixedValue'),
                label: 'resting heart rate formula',
            );
        }

        unset(
            $athlete['maxHeartRateFormulaRanges'],
            $athlete['restingHeartRateFormulaRanges'],
            $athlete['restingHeartRateFormulaFixedValue'],
        );

        return $athlete;
    }

    /**
     * @return array<string, int>
     */
    private static function toDateRanges(Input $input, string $key, string $label): array
    {
        $rows = $input->array($key);
        if (null === $rows && $input->has($key)) {
            throw new InvalidHeartRateFormula(sprintf('Invalid date ranges provided for the %s', $label));
        }

        $ranges = [];
        foreach ($rows ?? [] as $row) {
            if (!is_array($row)) {
                throw new InvalidHeartRateFormula(sprintf('Invalid date ranges provided for the %s', $label));
            }

            $range = Input::from($row);
            $on = $range->string('on') ?? throw new InvalidHeartRateFormula(sprintf('Every date range of the %s needs a date', $label));
            if (isset($ranges[$on])) {
                throw new InvalidHeartRateFormula(sprintf('The %s cannot contain the same date more than once', $label));
            }

            $ranges[$on] = self::toHeartRate(
                value: $range->int('bpm'),
                label: $label,
            );
        }

        return $ranges;
    }

    private static function toHeartRate(?int $value, string $label): int
    {
        if (null === $value || $value <= 0) {
            throw new InvalidHeartRateFormula(sprintf('The %s needs a heart rate greater than zero', $label));
        }

        return $value;
    }
}
