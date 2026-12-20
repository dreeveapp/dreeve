<?php

declare(strict_types=1);

namespace App\Infrastructure\Tokenizer;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TokenDefinition implements TranslatableInterface
{
    private function __construct(
        private string $prefix,
        private string $key,
        /** @var \Closure(TranslatorInterface, ?string): string */
        private \Closure $description,
        private ?string $modifier,
        private bool $hasFixedModifier,
    ) {
    }

    /**
     * @param \Closure(TranslatorInterface, ?string): string $description
     */
    public static function create(
        string $prefix,
        string $key,
        \Closure $description,
        ?string $modifier = null,
        bool $hasFixedModifier = false,
    ): self {
        return new self(
            prefix: $prefix,
            key: $key,
            description: $description,
            modifier: $modifier,
            hasFixedModifier: $hasFixedModifier,
        );
    }

    public function matches(Token $token): bool
    {
        if ($token->getPrefix() !== $this->prefix || $token->getKey() !== $this->key) {
            return false;
        }
        if ($this->hasFixedModifier) {
            return $token->getModifier() === $this->modifier;
        }

        return null === $token->getModifier() || null !== $this->modifier;
    }

    public function getTokenString(): string
    {
        if ($this->hasFixedModifier) {
            return $this->getExampleTokenString();
        }

        return sprintf('[%s:%s]', $this->prefix, $this->key);
    }

    public function getExampleTokenString(): string
    {
        $suffix = null === $this->modifier ? '' : ':'.$this->modifier;

        return sprintf('[%s:%s%s]', $this->prefix, $this->key, $suffix);
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return ($this->description)($translator, $locale);
    }
}
