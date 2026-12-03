<?php

declare(strict_types=1);

namespace App\Domain\Media\DropZone;

use App\Domain\Media\ImageExtension;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\Path;

trait ProvideMediaItemsFromDropZonePayload
{
    /**
     * @return array{0: array<NewMediaItem>, 1: array<RemovedMediaItem>}
     */
    private static function parseMediaItems(Input $input, string $payloadKey): array
    {
        $newMediaItems = [];
        $removedMediaItems = [];
        if (!$input->has($payloadKey)) {
            return [$newMediaItems, $removedMediaItems];
        }

        $decodedMediaItems = Json::decode($input->string($payloadKey) ?? throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" field is invalid.', $payloadKey)));
        if (!is_array($decodedMediaItems)) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('The "%s" field is invalid.', $payloadKey));
        }

        foreach ($decodedMediaItems as $mediaItem) {
            $item = is_array($mediaItem) ? Input::from($mediaItem) : throw CouldNotDeserializeCommand::invalidPayload('Each image requires a valid "status".');
            $status = DropZoneItemStatus::tryFrom($item->string('status') ?? '') ?? throw CouldNotDeserializeCommand::invalidPayload('Each image requires a valid "status".');

            if (DropZoneItemStatus::NEW === $status) {
                $filename = $item->string('filename');
                $content = $item->string('content');
                if (null === $filename || null === $content) {
                    throw CouldNotDeserializeCommand::invalidPayload('A new image requires a "filename" and "content".');
                }

                $filename = Path::fromString($filename);
                if (!ImageExtension::isSupported($filename->getExtension())) {
                    throw CouldNotDeserializeCommand::invalidPayload('Unsupported image file type.');
                }

                $content = base64_decode($content, true);
                if (false === $content || '' === $content) {
                    throw CouldNotDeserializeCommand::invalidPayload('A new image has invalid "content".');
                }

                $newMediaItems[] = new NewMediaItem(
                    filename: $filename,
                    content: $content,
                );
            }
            if (DropZoneItemStatus::REMOVED === $status) {
                try {
                    $removedMediaItems[] = new RemovedMediaItem(MediaItemId::fromString($item->string('id') ?? throw CouldNotDeserializeCommand::invalidPayload('A removed image requires an "id".')));
                } catch (\InvalidArgumentException) {
                    throw CouldNotDeserializeCommand::invalidPayload('A removed image has an invalid "id".');
                }
            }
        }

        return [$newMediaItems, $removedMediaItems];
    }
}
