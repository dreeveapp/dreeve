<?php

declare(strict_types=1);

namespace App\Infrastructure\Theme;

use Symfony\Component\HttpFoundation\Request;

enum ImageTheme: string
{
    case LIGHT = 'light';
    case DARK = 'dark';

    public static function fromRequest(Request $request): self
    {
        return self::tryFrom((string) $request->query->get('theme')) ?? self::LIGHT;
    }

    /**
     * @return array{background: int, text: int, muted: int}
     */
    public function paletteForOg(): array
    {
        return match ($this) {
            self::LIGHT => ['background' => 0xFFFFFF, 'text' => 0x111827, 'muted' => 0x6B7280],
            self::DARK => ['background' => 0x202830, 'text' => 0xF0F6FC, 'muted' => 0x9198A1],
        };
    }

    /**
     * @return array{background: string, band: string, border: string, text: string, muted: string, faint: string, divider: string}
     */
    public function paletteForBadge(): array
    {
        return match ($this) {
            self::LIGHT => ['background' => '#ffffff', 'band' => '#F3F4F6', 'border' => '#E5E7EB', 'text' => '#111827', 'muted' => '#6B7280', 'faint' => '#9CA3AF', 'divider' => '#F3F4F6'],
            self::DARK => ['background' => '#202830', 'band' => '#151b23', 'border' => '#3E444D', 'text' => '#F0F6FC', 'muted' => '#9198A1', 'faint' => '#9198A1', 'divider' => '#262C36'],
        };
    }
}
