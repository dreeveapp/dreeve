<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\MediaLocation;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum LocationSuggestionConfidence: string implements TranslatableInterface
{
    case LOW = 'low';
    case MEDIUM = 'medium';
    case HIGH = 'high';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::LOW => $translator->trans('low', domain: 'admin', locale: $locale),
            self::MEDIUM => $translator->trans('medium', domain: 'admin', locale: $locale),
            self::HIGH => $translator->trans('high', domain: 'admin', locale: $locale),
        };
    }
}
