<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Tool;

use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\Time\Clock\Clock;

final readonly class GetAthleteDetails implements AITool
{
    public function __construct(
        private SettingsRepository $settingsRepository,
        private Clock $clock,
    ) {
    }

    public function getName(): string
    {
        return 'get_athlete_details';
    }

    public function getDescription(): string
    {
        return <<<DESC
            Retrieves the athlete’s personal details from the database.
            Use this tool when the user asks about their profile or personal information, such as weight or other stored attributes.
            The current weight is included with the date it was recorded on and its unit. It is null when no weight is recorded.
            Example requests include “Show my profile details” and “What is my current weight?”.
            DESC;
    }

    public function getParameters(): array
    {
        return [];
    }

    public function __invoke(ToolArguments $arguments): array
    {
        $weightHistory = $this->settingsRepository->athleteWeight()->getHistory(
            $this->settingsRepository->appearance()->getUnitSystem()
        );

        try {
            $currentWeight = $weightHistory->find($this->clock->now())->exportForAITooling();
        } catch (EntityNotFound) {
            $currentWeight = null;
        }

        return [
            ...$this->settingsRepository->general()->getAthlete()->exportForAITooling(),
            'currentWeight' => $currentWeight,
        ];
    }
}
