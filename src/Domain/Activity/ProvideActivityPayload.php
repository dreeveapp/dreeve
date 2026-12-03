<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

trait ProvideActivityPayload
{
    private static function parseCalories(Input $input): ?int
    {
        $calories = $input->roundedInt('calories');
        if (null === $calories && $input->has('calories')) {
            throw CouldNotDeserializeCommand::invalidPayload('The "calories" must be a positive number.');
        }
        if (null !== $calories && $calories < 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The "calories" must be a positive number.');
        }

        return $calories;
    }

    private static function parseStartDateTime(Input $input): SerializableDateTime
    {
        $startDateTime = $input->string('startDateTime') ?? throw CouldNotDeserializeCommand::invalidPayload('A "startDateTime" is required.');

        try {
            return SerializableDateTime::fromLocalDateTimeString($startDateTime);
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "startDateTime" is invalid.');
        }
    }

    private static function parseDurationInSeconds(Input $input): int
    {
        $duration = $input->input('duration') ?? throw CouldNotDeserializeCommand::invalidPayload('A "duration" is required.');
        $parts = [];
        foreach (['hours', 'minutes', 'seconds'] as $unit) {
            $value = $duration->int($unit);
            if (null === $value && $duration->has($unit)) {
                throw CouldNotDeserializeCommand::invalidPayload('The duration must consist of positive whole numbers.');
            }
            if (null !== $value && $value < 0) {
                throw CouldNotDeserializeCommand::invalidPayload('The duration must consist of positive whole numbers.');
            }
            $parts[$unit] = $value ?? 0;
        }

        $durationInSeconds = ($parts['hours'] * 3600) + ($parts['minutes'] * 60) + $parts['seconds'];
        if ($durationInSeconds <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The duration must be greater than zero.');
        }

        return $durationInSeconds;
    }

    private static function parsePositiveNumber(Input $input, string $key): float
    {
        $value = $input->float($key);
        if (null === $value && $input->has($key)) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a positive number.', $key));
        }
        if (null !== $value && $value < 0) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a positive number.', $key));
        }

        return $value ?? 0.0;
    }

    /**
     * @return array{?int, ?int}
     */
    private static function parseHeartRates(Input $input): array
    {
        $averageHeartRate = self::parseOptionalHeartRate(
            input: $input,
            key: 'averageHeartRate',
        );
        $maxHeartRate = self::parseOptionalHeartRate(
            input: $input,
            key: 'maxHeartRate',
        );

        if (null !== $averageHeartRate && null !== $maxHeartRate && $maxHeartRate < $averageHeartRate) {
            throw CouldNotDeserializeCommand::invalidPayload('The "maxHeartRate" cannot be lower than the "averageHeartRate".');
        }

        return [$averageHeartRate, $maxHeartRate];
    }

    private static function parseOptionalHeartRate(Input $input, string $key): ?int
    {
        $heartRate = $input->roundedInt($key);
        if (null === $heartRate && $input->has($key)) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a number greater than zero.', $key));
        }
        if (null !== $heartRate && $heartRate <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a number greater than zero.', $key));
        }

        return $heartRate;
    }
}
