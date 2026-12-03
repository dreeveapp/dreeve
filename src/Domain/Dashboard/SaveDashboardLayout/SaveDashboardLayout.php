<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\SaveDashboardLayout;

use App\Domain\Dashboard\Widget\ConfiguredWidgets;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;

#[SuppressesFlashMessage]
final readonly class SaveDashboardLayout extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    /**
     * @param list<array{id: string, width: int}> $orderedWidgets
     */
    private function __construct(
        private array $orderedWidgets,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        $layout = $input->array('layout');
        if (null === $layout || [] === $layout || !array_is_list($layout)) {
            throw CouldNotDeserializeCommand::invalidPayload('A non-empty "layout" list is required.');
        }

        $orderedWidgets = [];
        foreach ($layout as $item) {
            $widget = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each layout item requires a non-empty "id".');
            $id = $widget->string('id') ?? throw CouldNotDeserializeCommand::invalidPayload('Each layout item requires a non-empty "id".');

            $width = $widget->int('width');
            if (!in_array($width, ConfiguredWidgets::WIDTHS, true)) {
                throw CouldNotDeserializeCommand::invalidPayload(sprintf('Each layout item requires a "width" that is one of [%s].', implode(', ', ConfiguredWidgets::WIDTHS)));
            }

            $orderedWidgets[] = ['id' => $id, 'width' => $width];
        }

        return new self($orderedWidgets);
    }

    /**
     * @return list<array{id: string, width: int}>
     */
    public function getOrderedWidgets(): array
    {
        return $this->orderedWidgets;
    }
}
