<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Zwift\ZwiftLevel;
use App\Domain\Zwift\ZwiftRacingScore;
use App\Infrastructure\Serialization\Input;

final readonly class ZwiftSettings
{
    private function __construct(
        private ?ZwiftLevel $zwiftLevel,
        private ?ZwiftRacingScore $zwiftRacingScore,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $input = Input::from($data ?? []);

        return new self(
            zwiftLevel: ZwiftLevel::fromOptionalInt($input->int('level')),
            zwiftRacingScore: ZwiftRacingScore::fromOptionalInt($input->int('racingScore')),
        );
    }

    public function getZwiftLevel(): ?ZwiftLevel
    {
        return $this->zwiftLevel;
    }

    public function getZwiftRacingScore(): ?ZwiftRacingScore
    {
        return $this->zwiftRacingScore;
    }
}
