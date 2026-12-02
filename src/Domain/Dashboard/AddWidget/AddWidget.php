<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\AddWidget;

use App\Domain\Dashboard\Widget\WidgetName;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\Serialization\Input;

final readonly class AddWidget extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private WidgetName $widgetName,
    ) {
    }

    public static function fromPayload(array $payload): self
    {
        return new self(
            widgetName: WidgetName::fromConfigValue(Input::from($payload)->string('widget') ?? throw CouldNotDeserializeCommand::invalidPayload('A "widget" is required.')),
        );
    }

    public function getWidgetName(): WidgetName
    {
        return $this->widgetName;
    }
}
