<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\Serialization\Input;

trait ProvideRaceDistanceFromPayload
{
    private static function parseRaceDistance(Input $input, ActivityCollectionType $type): Kilometer|Mile|null
    {
        if (ActivityCollectionType::RACE !== $type || !$input->has('raceDistance')) {
            return null;
        }

        $raceDistance = $input->float('raceDistance');
        if (null === $raceDistance || $raceDistance <= 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The "raceDistance" must be a number greater than 0.');
        }

        return match ($input->string('raceDistanceUnit')) {
            'km' => Kilometer::from($raceDistance),
            'mi' => Mile::from($raceDistance),
            default => throw CouldNotDeserializeCommand::invalidPayload('The "raceDistanceUnit" is invalid.'),
        };
    }
}
