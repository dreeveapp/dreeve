<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Integration\AI\AIApiKey;
use App\Domain\Integration\AI\AIProvider;
use App\Domain\Integration\AI\Chat\ChatCommands;
use App\Domain\Integration\AI\InvalidAIConfiguration;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\String\Url;

final readonly class AISettings
{
    /**
     * @param array<mixed> $configuration
     */
    private function __construct(
        private bool $aiChatEnabled,
        private bool $aiMediaLocationSuggestionEnabled,
        private ?AIProvider $provider,
        #[\SensitiveParameter]
        private array $configuration,
        private ChatCommands $chatCommands,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $ai = Input::from($data ?? [])->input('ai') ?? Input::from([]);
        $aiEnabled = ($ai->bool('enabled') ?? false) && ($ai->bool('enableUI') ?? true);

        $provider = null;
        $config = [];
        if ($aiEnabled) {
            $providerName = $ai->string('provider') ?? throw new InvalidAIConfiguration('Provider cannot be empty');
            $provider = AIProvider::tryFrom($providerName) ?? throw new InvalidAIConfiguration(sprintf('AI provider "%s" is not supported', $providerName));
            $config = $ai->array('configuration') ?: throw new InvalidAIConfiguration('Config cannot be empty');

            if ($provider->requiresApiKey() && AIApiKey::fromServerVar()->isEmpty()) {
                throw new InvalidAIConfiguration('API key cannot be empty');
            }

            $configuration = Input::from($config);
            foreach ($provider->getRequiredConfigKeys() as $key) {
                if (null === $configuration->string($key)) {
                    throw new InvalidAIConfiguration(sprintf('%s cannot be empty', ucfirst($key)));
                }
            }

            if (AIProvider::OLLAMA === $provider) {
                Url::fromString((string) $configuration->string('url'));
            }
        }

        return new self(
            aiChatEnabled: $aiEnabled && ($ai->input('agent')?->bool('enabled') ?? true),
            aiMediaLocationSuggestionEnabled: true === $provider?->supportsMediaLocationSuggestions()
                && ($ai->input('mediaLocation')?->bool('enabled') ?? false),
            provider: $provider,
            configuration: $config,
            chatCommands: ChatCommands::fromArray($ai->input('agent')?->array('commands') ?? []),
        );
    }

    public function isAIChatEnabled(): bool
    {
        return $this->aiChatEnabled;
    }

    public function isAIMediaLocationSuggestionEnabled(): bool
    {
        return $this->aiMediaLocationSuggestionEnabled;
    }

    public function getChatCommands(): ChatCommands
    {
        return $this->chatCommands;
    }

    public function getAIProvider(): AIProvider
    {
        return $this->provider ?? throw new InvalidAIConfiguration('Provider cannot be empty');
    }

    /**
     * @return array<mixed>
     */
    public function getAIConfiguration(): array
    {
        return $this->configuration;
    }
}
