<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Tool;

use App\Domain\Athlete\Weight\AthleteWeight;
use App\Domain\Settings\SettingsRepository;

final readonly class GetAthleteWeightHistory implements AITool
{
    private const int DEFAULT_LIMIT = 10;
    private const int MAX_LIMIT = 250;

    public function __construct(
        private SettingsRepository $settingsRepository,
    ) {
    }

    public function getName(): string
    {
        return 'get_athlete_weight_history';
    }

    public function getDescription(): string
    {
        return <<<DESC
            Retrieves the athlete’s body weight history, sorted from newest to oldest.
            By default only the 10 most recent weights are returned. Raise the "limit" when you need older weights.
            Compare "totalWeightCount" with the number of returned weights: if it is higher, do not present the list as complete.
            Use this tool when the user asks how their body weight changed over time.
            When the user only asks for their current weight, use get_athlete_details instead.
            Example requests include “How did my weight change?” and “Show my weight history”.
            DESC;
    }

    public function getParameters(): array
    {
        return [
            ToolParameter::integer(
                name: 'limit',
                description: 'Maximum number of weights to return, newest first. Defaults to 10, at most 250.',
            ),
        ];
    }

    public function __invoke(ToolArguments $arguments): array
    {
        $limit = clamp($arguments->getInt('limit') ?? self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);
        $weights = $this->settingsRepository->athleteWeight()->getHistory(
            $this->settingsRepository->appearance()->getUnitSystem()
        )->findAll();

        return [
            'weights' => array_map(
                static fn (AthleteWeight $weight): array => $weight->exportForAITooling(),
                array_slice($weights, 0, $limit),
            ),
            'totalWeightCount' => count($weights),
        ];
    }
}
