<?php

declare(strict_types=1);

namespace App\Domain\Media\UpdateMediaItem;

use App\Domain\Media\MediaItemId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

final readonly class UpdateMediaItem extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private MediaItemId $mediaItemId,
        private ?Coordinate $coordinate,
        private ?SerializableDateTime $takenOn,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);
        $mediaItemId = $input->string('mediaItemId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "mediaItemId" is required.');

        try {
            $mediaItemId = MediaItemId::fromString($mediaItemId);
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "mediaItemId" is invalid.');
        }

        $coordinate = null;
        if ($input->has('latitude') || $input->has('longitude')) {
            if (!$input->has('latitude') || !$input->has('longitude')) {
                throw CouldNotDeserializeCommand::invalidPayload('Both "latitude" and "longitude" are required.');
            }

            $latitude = $input->float('latitude');
            $longitude = $input->float('longitude');
            if (null === $latitude || null === $longitude) {
                throw CouldNotDeserializeCommand::invalidPayload('The "latitude" or "longitude" is invalid.');
            }

            try {
                $coordinate = Coordinate::createFromLatAndLng(
                    latitude: Latitude::fromString((string) $latitude),
                    longitude: Longitude::fromString((string) $longitude),
                );
            } catch (\InvalidArgumentException) {
                throw CouldNotDeserializeCommand::invalidPayload('The "latitude" or "longitude" is invalid.');
            }
        }

        $takenOn = $input->string('takenOn');
        if (null !== $takenOn) {
            try {
                $takenOn = SerializableDateTime::fromLocalDateTimeString($takenOn);
            } catch (\InvalidArgumentException) {
                throw CouldNotDeserializeCommand::invalidPayload('The "takenOn" is invalid.');
            }
        }

        return new self(
            mediaItemId: $mediaItemId,
            coordinate: $coordinate,
            takenOn: $takenOn,
        );
    }

    public function getMediaItemId(): MediaItemId
    {
        return $this->mediaItemId;
    }

    public function getCoordinate(): ?Coordinate
    {
        return $this->coordinate;
    }

    public function getTakenOn(): ?SerializableDateTime
    {
        return $this->takenOn;
    }
}
