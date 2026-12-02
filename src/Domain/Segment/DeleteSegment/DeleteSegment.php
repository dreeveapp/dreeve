<?php

declare(strict_types=1);

namespace App\Domain\Segment\DeleteSegment;

use App\Domain\Segment\SegmentId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteSegment extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private SegmentId $segmentId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);

        return new self(
            segmentId: SegmentId::fromString($input->string('segmentId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "segmentId" is required.')),
        );
    }

    public function getSegmentId(): SegmentId
    {
        return $this->segmentId;
    }
}
