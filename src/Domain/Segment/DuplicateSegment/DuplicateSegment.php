<?php

declare(strict_types=1);

namespace App\Domain\Segment\DuplicateSegment;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Segment\SegmentId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\ProvidesFlashMessage;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\String\Name;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class DuplicateSegment extends DomainCommand implements DeserializableCommand, ProvidesFlashMessage
{
    use ProvidesCommandName;

    private function __construct(
        private SegmentId $segmentId,
        private Name $name,
        private SportType $sportType,
        private bool $isFavourite,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $segmentId = SegmentId::fromString($input->string('segmentId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "segmentId" is required.'));
        $name = Name::fromString($input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.'));

        $sportType = SportType::tryFrom($input->string('sportType') ?? '');
        if (!$sportType?->getActivityType()->supportsDistanceAndElevation()) {
            throw CouldNotDeserializeCommand::invalidPayload('A valid "sportType" is required.');
        }

        return new self(
            segmentId: $segmentId,
            name: $name,
            sportType: $sportType,
            isFavourite: $input->bool('isFavourite') ?? false,
        );
    }

    public function getSegmentId(): SegmentId
    {
        return $this->segmentId;
    }

    public function getName(): Name
    {
        return $this->name;
    }

    public function getSportType(): SportType
    {
        return $this->sportType;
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
