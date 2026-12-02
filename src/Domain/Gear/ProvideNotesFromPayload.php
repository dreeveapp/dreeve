<?php

declare(strict_types=1);

namespace App\Domain\Gear;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;

trait ProvideNotesFromPayload
{
    private static function parseNotes(Input $input): ?string
    {
        $notes = $input->string('notes');
        if (null === $notes && $input->has('notes')) {
            throw CouldNotDeserializeCommand::invalidPayload('"notes" must be a string.');
        }

        return $notes;
    }
}
