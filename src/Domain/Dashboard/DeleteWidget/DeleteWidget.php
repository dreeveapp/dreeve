<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\DeleteWidget;

use App\Domain\Dashboard\DashboardWidgetId;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class DeleteWidget extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private DashboardWidgetId $dashboardWidgetId,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            dashboardWidgetId: DashboardWidgetId::fromString(Input::from($payload)->string('dashboardWidgetId') ?? throw CouldNotDeserializeCommand::invalidPayload('A "dashboardWidgetId" is required.')),
        );
    }

    public function getDashboardWidgetId(): DashboardWidgetId
    {
        return $this->dashboardWidgetId;
    }
}
