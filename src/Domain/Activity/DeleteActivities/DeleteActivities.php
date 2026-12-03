<?php

declare(strict_types=1);

namespace App\Domain\Activity\DeleteActivities;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteActivities extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    public function __construct(
        private ActivityIds $activityIds,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $activityIds = $input->strings('activityIds');
        if (null === $activityIds || [] === $activityIds) {
            throw CouldNotDeserializeCommand::invalidPayload('A non-empty "activityIds" list is required.');
        }

        return new self(ActivityIds::fromArray(array_map(
            ActivityId::fromString(...),
            $activityIds,
        )));
    }

    public function getActivityIds(): ActivityIds
    {
        return $this->activityIds;
    }
}
