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

    public function palette(): Palette
    {
        return match ($this) {
            self::LIGHT => new Palette(
                background: '#ffffff',
                band: '#F3F4F6',
                border: '#E5E7EB',
                text: '#111827',
                muted: '#6B7280',
                faint: '#9CA3AF',
                divider: '#F3F4F6',
            ),
            self::DARK => new Palette(
                background: '#202830',
                band: '#151b23',
                border: '#3E444D',
                text: '#F0F6FC',
                muted: '#9198A1',
                faint: '#9198A1',
                divider: '#262C36',
            ),
        };
    }
}
