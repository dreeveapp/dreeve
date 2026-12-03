<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Infrastructure\Daemon\Cron\ConfiguredCronActions;
use App\Infrastructure\Daemon\Cron\CronActionId;
use App\Infrastructure\Serialization\Input;

final readonly class DaemonSettings
{
    private function __construct(
        private ConfiguredCronActions $configuredCronActions,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $storedCron = Input::from($data ?? [])->input('cron') ?? Input::from([]);

        // The cron actions are a fixed, hardcoded set (see CronActionId), so we always build the full
        // catalog, backfilling defaults for any action absent from storage.
        $config = [];
        foreach (CronActionId::cases() as $actionId) {
            $stored = $storedCron->input($actionId->value) ?? Input::from([]);

            $config[] = [
                'action' => $actionId->value,
                'expression' => $stored->string('expression') ?? $actionId->defaultCronExpression(),
                'enabled' => $stored->bool('enabled') ?? false,
            ];
        }

        return new self(
            configuredCronActions: ConfiguredCronActions::fromConfig($config),
        );
    }

    public function getConfiguredCronActions(): ConfiguredCronActions
    {
        return $this->configuredCronActions;
    }
}
