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
        private ?string $exampleModifier,
        /** @var string[] */
        private array $fixedModifiers,
    ) {
    }

    /**
     * @param \Closure(TranslatorInterface, ?string): string $description
     * @param string[]                                       $fixedModifiers
     */
    public static function create(
        string $prefix,
        string $key,
        \Closure $description,
        ?string $exampleModifier = null,
        array $fixedModifiers = [],
    ): self {
        return new self(
            prefix: $prefix,
            key: $key,
            description: $description,
            exampleModifier: $exampleModifier,
            fixedModifiers: $fixedModifiers,
        );
    }

    public function matches(Token $token): bool
    {
        if ($token->getPrefix() !== $this->prefix || $token->getKey() !== $this->key) {
            return false;
        }
        if ([] !== $this->fixedModifiers) {
            return in_array($token->getModifier(), $this->fixedModifiers, true);
        }

        return null === $token->getModifier() || null !== $this->exampleModifier;
    }

    public function getTokenString(): string
    {
        return sprintf('[%s:%s]', $this->prefix, $this->key);
    }

    /**
     * @return string[]
     */
    public function getExampleTokenStrings(): array
    {
        $modifiers = $this->fixedModifiers ?: [$this->exampleModifier];

        return array_map(
            fn (?string $modifier): string => null === $modifier
                ? $this->getTokenString()
                : sprintf('[%s:%s:%s]', $this->prefix, $this->key, $modifier),
            $modifiers,
        );
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return ($this->description)($translator, $locale);
    }
}
