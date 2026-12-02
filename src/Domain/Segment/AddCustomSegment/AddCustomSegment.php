<?php

declare(strict_types=1);

namespace App\Domain\Segment\AddCustomSegment;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityReference;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\ProvidesFlashMessage;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\String\Name;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class AddCustomSegment extends DomainCommand implements DeserializableCommand, ProvidesFlashMessage
{
    use ProvidesCommandName;

    private function __construct(
        private ActivityId $activityId,
        private int $startIndex,
        private int $endIndex,
        private Name $name,
        private bool $isFavourite,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);
        $activityReference = $input->string('activityId') ?? throw CouldNotDeserializeCommand::invalidPayload('An "activityId" is required.');

        try {
            $activityId = ActivityReference::parse($activityReference);
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "activityId" does not contain a valid activity id.');
        }

        $name = $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.');

        $startIndex = $input->int('startIndex');
        if (null === $startIndex || $startIndex < 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The "startIndex" must be a positive whole number.');
        }

        $endIndex = $input->int('endIndex');
        if (null === $endIndex || $endIndex < 0) {
            throw CouldNotDeserializeCommand::invalidPayload('The "endIndex" must be a positive whole number.');
        }

        if ($startIndex >= $endIndex) {
            throw CouldNotDeserializeCommand::invalidPayload('The end of the segment must come after its start.');
        }

        return new self(
            activityId: $activityId,
            startIndex: $startIndex,
            endIndex: $endIndex,
            name: Name::fromString($name),
            isFavourite: $input->bool('isFavourite') ?? false,
        );
    }

    public function getActivityId(): ActivityId
    {
        return $this->activityId;
    }

    public function getStartIndex(): int
    {
        return $this->startIndex;
    }

    public function getEndIndex(): int
    {
        return $this->endIndex;
    }

    public function getName(): Name
    {
        return $this->name;
    }

    public function isFavourite(): bool
    {
        return $this->isFavourite;
    }

    public function getFlashMessage(): TranslatableInterface
    {
        return new TranslatableMessage('The segment has been created. Its efforts will show up after the next import run.', domain: 'admin');
    }
}
