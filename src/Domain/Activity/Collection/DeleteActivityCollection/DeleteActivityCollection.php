<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection\DeleteActivityCollection;

use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteActivityCollection extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private ActivityCollectionId $activityCollectionId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            activityCollectionId: ActivityCollectionId::fromString(Input::from($payload)->string('activityCollectionId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "activityCollectionId" is required.')),
        );
    }

    public function getActivityCollectionId(): ActivityCollectionId
    {
        return $this->activityCollectionId;
    }
}
