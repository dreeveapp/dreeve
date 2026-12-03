<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;

trait ProvideCaloriesFromPayload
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
}
