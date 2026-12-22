<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\Tokenizer\Token;
use App\Infrastructure\Tokenizer\TokenDefinition;
use App\Infrastructure\Tokenizer\TokenizerContext;
use App\Infrastructure\Tokenizer\TokenProvider;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class AutomationCounterTokenProvider implements TokenProvider
{
    private const string PREFIX = 'counter';

    public function __construct(
        private AutomationCounterRepository $repository,
    ) {
    }

    public function getPrefix(): string
    {
        return self::PREFIX;
    }

    public function getTokenDefinitions(): array
    {
        return array_map(
            fn (AutomationCounter $counter): TokenDefinition => TokenDefinition::create(
                prefix: self::PREFIX,
                key: $counter->getId()->toUnprefixedString(),
                description: fn (TranslatorInterface $translator, ?string $locale): string => $translator->trans(
                    'Custom counter: {name}',
                    ['{name}' => $counter->getName()],
                    'admin',
                    $locale,
                ),
            ),
            $this->repository->findAll(),
        );
    }

    public function resolve(Token $token, TokenizerContext $context): ?string
    {
        $session = $context->get(AutomationCounterSession::class);
        if (!$session instanceof AutomationCounterSession) {
            return null;
        }

        try {
            $id = AutomationCounterId::fromUnprefixed($token->getKey());
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $session->resolve($id);
    }
}
