<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

trait ProvideManuallyAddedActivityPayload
{
    private static function parseWorkoutType(Input $input): ?WorkoutType
    {
        if (null === $workoutType = $input->string('workoutType')) {
            return null;
        }

        return WorkoutType::tryFrom($workoutType) ?? throw CouldNotDeserializeCommand::invalidPayload('The "workoutType" is invalid.');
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
        $duration = Input::from($input->array('duration') ?? throw CouldNotDeserializeCommand::invalidPayload('A "duration" is required.'));
        $parts = [];
        foreach (['hours', 'minutes', 'seconds'] as $unit) {
            $value = $duration->int($unit) ?? ($duration->has($unit) ? null : 0);
            if (null === $value || $value < 0) {
                throw CouldNotDeserializeCommand::invalidPayload('The duration must consist of positive whole numbers.');
            }
            $parts[$unit] = $value;
        }

        $durationInSeconds = ($parts['hours'] * 3600) + ($parts['minutes'] * 60) + $parts['seconds'];
        if ($durationInSeconds <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The duration must be greater than zero.');
        }

        return $durationInSeconds;
    }

    private static function parsePositiveNumber(Input $input, string $key): float
    {
        $value = $input->float($key) ?? ($input->has($key) ? null : 0.0);
        if (null === $value || $value < 0) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a positive number.', $key));
        }

        return $value;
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
        if (null === $heartRate && !$input->has($key)) {
            return null;
        }
        if (null === $heartRate || $heartRate <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" must be a number greater than zero.', $key));
        }

        return $heartRate;
    }
}
