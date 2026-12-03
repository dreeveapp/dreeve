<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\UpdateGearMaintenanceComponent;

use App\Domain\Gear\Maintenance\GearComponentId;
use App\Domain\Gear\Maintenance\Installation\GearComponentInstallations;
use App\Domain\Gear\Maintenance\ProvideGearMaintenanceComponentPayload;
use App\Domain\Gear\Maintenance\Task\MaintenanceTasks;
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
use App\Infrastructure\ValueObject\String\Name;
use Money\Money;

final readonly class UpdateGearMaintenanceComponent extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;
    use ProvideGearMaintenanceComponentPayload;
    use ProvideNotesFromPayload;
    use ProvidePurchasePriceFromPayload;
    use ProvideMediaItemsFromDropZonePayload;

    private function __construct(
        private GearComponentId $gearComponentId,
        private Name $label,
        private GearComponentInstallations $installations,
        private ?NewMediaItem $newMediaItem,
        private ?RemovedMediaItem $removedMediaItem,
        private ?Money $purchasePrice,
        private MaintenanceTasks $maintenanceTasks,
        private bool $isRetired,
        private ?string $notes,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);
        [$newMediaItems, $removedMediaItems] = self::parseMediaItems(
            input: $input,
            payloadKey: 'mediaItem',
        );

        return new self(
            gearComponentId: GearComponentId::fromString($input->string('gearComponentId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "gearComponentId" is required.')),
            label: Name::fromString($input->string('label') ?? throw CouldNotDeserializeCommand::invalidPayload('A non-empty "label" is required.')),
            installations: self::parseInstallations($input),
            newMediaItem: $newMediaItems[0] ?? null,
            removedMediaItem: $removedMediaItems[0] ?? null,
            purchasePrice: self::parsePurchasePrice($input),
            maintenanceTasks: self::parseMaintenanceTasks(
                input: $input,
                generateMissingIds: true,
            ),
            isRetired: $input->bool('isRetired') ?? false,
            notes: self::parseNotes($input),
        );
    }

    public function getGearComponentId(): GearComponentId
    {
        return $this->gearComponentId;
    }

    public function getLabel(): Name
    {
        return $this->label;
    }

    public function getInstallations(): GearComponentInstallations
    {
        return $this->installations;
    }

    public function getNewMediaItem(): ?NewMediaItem
    {
        return $this->newMediaItem;
    }

    public function getRemovedMediaItem(): ?RemovedMediaItem
    {
        return $this->removedMediaItem;
    }

    public function getPurchasePrice(): ?Money
    {
        return $this->purchasePrice;
    }

    public function getMaintenanceTasks(): MaintenanceTasks
    {
        return $this->maintenanceTasks;
    }

    public function isRetired(): bool
    {
        return $this->isRetired;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }
}
