<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance\UpdateGearMaintenanceConfig;

use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class UpdateGearMaintenanceConfig extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private bool $isFeatureEnabled,
        private bool $ignoreRetiredGear,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);

        return new self(
            isFeatureEnabled: $input->bool('enabled') ?? false,
            ignoreRetiredGear: $input->bool('ignoreRetiredGear') ?? false,
        );
    }

    public function isFeatureEnabled(): bool
    {
        return $this->isFeatureEnabled;
    }

    public function ignoreRetiredGear(): bool
    {
        return $this->ignoreRetiredGear;
    }
}
