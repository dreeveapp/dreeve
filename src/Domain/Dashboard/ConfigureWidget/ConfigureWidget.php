<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\ConfigureWidget;

use App\Domain\Dashboard\DashboardWidgetId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class ConfigureWidget extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    /**
     * @param array<string, mixed> $configuration
     */
    private function __construct(
        private DashboardWidgetId $dashboardWidgetId,
        private array $configuration,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        $input = Input::from($payload);

        return new self(
            dashboardWidgetId: DashboardWidgetId::fromString($input->string('dashboardWidgetId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "dashboardWidgetId" is required.')),
            configuration: $input->array('config') ?? ($input->has('config') ? throw CouldNotDeserializeCommand::invalidPayload('The "config" must be an object.') : []),
        );
    }

    public function getDashboardWidgetId(): DashboardWidgetId
    {
        return $this->dashboardWidgetId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfiguration(): array
    {
        return $this->configuration;
    }
}
