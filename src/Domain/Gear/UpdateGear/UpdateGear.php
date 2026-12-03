<?php

declare(strict_types=1);

namespace App\Domain\Gear\UpdateGear;

use App\Domain\Gear\GearId;
use App\Domain\Gear\GearStatus;
use App\Domain\Gear\ProvideNotesFromPayload;
use App\Domain\Gear\ProvidePurchasePriceFromPayload;
use App\Domain\Media\DropZone\ProvideMediaItemsFromDropZonePayload;
use App\Domain\Media\DropZone\RemovedMediaItem;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use Money\Money;

final readonly class UpdateGear extends DomainCommand implements DeserializableCommand
{
    use ProvideNotesFromPayload;
    use ProvidePurchasePriceFromPayload;
    use ProvideMediaItemsFromDropZonePayload;
    use ProvidesCommandName;

    private function __construct(
        private GearId $gearId,
        private string $name,
        private bool $isRetired,
        private ?Money $purchasePrice,
        private ?NewMediaItem $newMediaItem,
        private ?RemovedMediaItem $removedMediaItem,
        private ?string $notes,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        [$newMediaItems, $removedMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'mediaItem',
        );
        $gearId = GearId::fromString($input->string('gearId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearId" is required.'));
        $name = $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.');
        $status = GearStatus::tryFrom($input->string('status') ?? GearStatus::ACTIVE->value) ?? throw CouldNotDeserializeCommand::invalidPayload('The status is invalid.');

        return new self(
            gearId: $gearId,
            name: $name,
            isRetired: GearStatus::RETIRED === $status,
            purchasePrice: self::parsePurchasePrice($input),
            newMediaItem: $newMediaItems[0] ?? null,
            removedMediaItem: $removedMediaItems[0] ?? null,
            notes: self::parseNotes($input),
        );
    }

    public function getGearId(): GearId
    {
        return $this->gearId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isRetired(): bool
    {
        return $this->isRetired;
    }

    public function getPurchasePrice(): ?Money
    {
        return $this->purchasePrice;
    }

    public function getNewMediaItem(): ?NewMediaItem
    {
        return $this->newMediaItem;
    }

    public function getRemovedMediaItem(): ?RemovedMediaItem
    {
        return $this->removedMediaItem;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }
}
