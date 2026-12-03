<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Athlete\Weight\AthleteWeightHistory;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Serialization\Input;

final readonly class AthleteWeightSettings
{
    /**
     * @param array<int|string, mixed> $weightHistory
     */
    private function __construct(
        private array $weightHistory,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        return new self(Input::from($data ?? [])->array(SettingsName::WEIGHT_HISTORY->value) ?? []);
    }

    public function getHistory(UnitSystem $unitSystem): AthleteWeightHistory
    {
        return AthleteWeightHistory::fromArray($this->weightHistory, $unitSystem);
    }
}
