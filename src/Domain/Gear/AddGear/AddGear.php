<?php

declare(strict_types=1);

namespace App\Domain\Gear\AddGear;

use App\Domain\Gear\GearStatus;
use App\Domain\Gear\ProvideNotesFromPayload;
use App\Domain\Gear\ProvidePurchasePriceFromPayload;
use App\Domain\Media\DropZone\ProvideMediaItemsFromDropZonePayload;
use App\Domain\Media\NewMediaItem;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use Money\Money;

final readonly class AddGear extends DomainCommand implements DeserializableCommand
{
    use ProvideNotesFromPayload;
    use ProvidePurchasePriceFromPayload;
    use ProvideMediaItemsFromDropZonePayload;
    use ProvidesCommandName;

    private function __construct(
        private string $name,
        private bool $isRetired,
        private ?Money $purchasePrice,
        private ?NewMediaItem $newMediaItem,
        private ?string $notes,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        [$newMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'mediaItem',
        );
        $name = $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.');
        $status = GearStatus::tryFrom($input->string('status') ?? GearStatus::ACTIVE->value) ?? throw CouldNotDeserializeCommand::invalidPayload('The status is invalid.');

        return new self(
            name: $name,
            isRetired: GearStatus::RETIRED === $status,
            purchasePrice: self::parsePurchasePrice($input),
            newMediaItem: $newMediaItems[0] ?? null,
            notes: self::parseNotes($input),
        );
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

    public function getNotes(): ?string
    {
        return $this->notes;
    }
}
