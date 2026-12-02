<?php

declare(strict_types=1);

namespace App\Domain\Gear\RecordingDevice\UpdateRecordingDevice;

use App\Domain\Gear\ProvidePurchasePriceFromPayload;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;
use Money\Money;

final readonly class UpdateRecordingDevice extends DomainCommand implements DeserializableCommand
{
    use ProvidePurchasePriceFromPayload;
    use ProvidesCommandName;

    private function __construct(
        private string $name,
        private ?Money $purchasePrice,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);

        return new self(
            name: $input->string('name') ?? throw CouldNotDeserializeCommand::invalidPayload('A "name" is required.'),
            purchasePrice: self::parsePurchasePrice($input),
        );
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPurchasePrice(): ?Money
    {
        return $this->purchasePrice;
    }
}
