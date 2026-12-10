<?php

declare(strict_types=1);

namespace App\Application\PageMetadata;

enum OpenGraphImageTheme: string
{
    case LIGHT = 'light';
    case DARK = 'dark';

    public function backgroundColor(): int
    {
        return match ($this) {
            self::LIGHT => 0xFFFFFF,
            self::DARK => 0x202830,
        };
    }

    public function textColor(): int
    {
        return match ($this) {
            self::LIGHT => 0x111827,
            self::DARK => 0xF0F6FC,
        };
    }

    public function mutedColor(): int
    {
        return match ($this) {
            self::LIGHT => 0x6B7280,
            self::DARK => 0x9198A1,
        };
    }
}
