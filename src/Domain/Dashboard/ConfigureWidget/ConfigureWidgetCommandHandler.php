<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\ConfigureWidget;

use App\Domain\Dashboard\DashboardLayoutRepository;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\ConfiguredWidget;
use App\Domain\Dashboard\Widget\ConfiguredWidgets;
use App\Domain\Dashboard\Widget\RendersWithoutTitle;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Serialization\Input;

final readonly class ConfigureWidgetCommandHandler implements CommandHandler
{
    public function __construct(
        private ConfiguredWidgets $configuredWidgets,
        private DashboardLayoutRepository $dashboardLayoutRepository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof ConfigureWidget);

        $configuredWidget = $this->configuredWidgets->find($command->getDashboardWidgetId());
        if (!$configuredWidget instanceof ConfiguredWidget) {
            throw new \RuntimeException(sprintf('Dashboard widget "%s" does not exist.', $command->getDashboardWidgetId()));
        }

        $configuration = $this->coerce(
            defaults: $configuredWidget->getWidget()->getDefaultConfiguration(),
            submitted: $command->getConfiguration(),
        );

        if (!$configuredWidget->getWidget() instanceof RendersWithoutTitle) {
            $submittedTitle = $command->getConfiguration()[WidgetConfiguration::TITLE] ?? null;
            $title = is_scalar($submittedTitle) ? trim((string) $submittedTitle) : '';

            if (mb_strlen($title) > WidgetConfiguration::MAX_TITLE_LENGTH) {
                throw CouldNotProcessCommand::withReason(sprintf('The widget title may not be longer than %d characters.', WidgetConfiguration::MAX_TITLE_LENGTH));
            }

            $configuration->add(
                key: WidgetConfiguration::TITLE,
                value: '' !== $title ? $title : null
            );
        }

        try {
            $configuredWidget->getWidget()->guardValidConfiguration($configuration);
        } catch (InvalidDashboardLayout $e) {
            throw CouldNotProcessCommand::withReason($e->getMessage());
        }

        $this->dashboardLayoutRepository->updateWidgetConfiguration(
            dashboardWidgetId: $command->getDashboardWidgetId(),
            configuration: $configuration->toArray(),
        );
    }

    /**
     * @param array<string, mixed> $submitted
     */
    private function coerce(WidgetConfiguration $defaults, array $submitted): WidgetConfiguration
    {
        $configuration = WidgetConfiguration::empty();

        $input = Input::from($submitted);

        foreach ($defaults->toArray() as $key => $default) {
            $configuration->add(
                key: $key,
                value: match (true) {
                    is_bool($default) => $input->bool($key) ?? false,
                    is_int($default) => $input->int($key) ?? $default,
                    is_float($default) => $input->float($key) ?? $default,
                    is_array($default) => $input->array($key) ?? [],
                    is_string($default) => $input->string($key) ?? $default,
                    default => $input->string($key),
                },
            );
        }

        return $configuration;
    }
}
