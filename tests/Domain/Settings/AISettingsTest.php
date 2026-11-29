<?php

declare(strict_types=1);

namespace App\Tests\Domain\Settings;

use App\Domain\Integration\AI\AIProvider;
use App\Domain\Integration\AI\Chat\InvalidChatCommandsConfig;
use App\Domain\Integration\AI\InvalidAIConfiguration;
use App\Domain\Settings\AISettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AISettingsTest extends TestCase
{
    private ?string $originalAIApiKey = null;

    public function testItAppliesDefaultsForAnEmptyConfiguration(): void
    {
        $settings = AISettings::fromArray([]);

        $this->assertFalse($settings->isAIChatEnabled());
        $this->assertFalse($settings->isAIMediaLocationSuggestionEnabled());
        $this->assertSame([], $settings->getChatCommands()->jsonSerialize());
    }

    public function testItEnablesTheAIIntegration(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'enabled' => true,
                'provider' => 'openAI',
                'configuration' => ['key' => 'my-key', 'model' => 'cool-model'],
            ],
        ]);

        $this->assertTrue($settings->isAIChatEnabled());
        $this->assertFalse($settings->isAIMediaLocationSuggestionEnabled());
        $this->assertSame(AIProvider::OPEN_AI, $settings->getAIProvider());
        $this->assertSame(['key' => 'my-key', 'model' => 'cool-model'], $settings->getAIConfiguration());
    }

    public function testItKeepsTheAIIntegrationDisabledWhenTheUIWasDisabled(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'enabled' => true,
                'enableUI' => false,
                'provider' => 'openAI',
                'configuration' => ['key' => 'my-key', 'model' => 'cool-model'],
            ],
        ]);

        $this->assertFalse($settings->isAIChatEnabled());
    }

    public function testItTogglesTheAIFeaturesSeparately(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'enabled' => true,
                'provider' => 'openAI',
                'configuration' => ['key' => 'my-key', 'model' => 'cool-model'],
                'agent' => ['enabled' => '0'],
                'mediaLocation' => ['enabled' => '1'],
            ],
        ]);

        $this->assertFalse($settings->isAIChatEnabled());
        $this->assertTrue($settings->isAIMediaLocationSuggestionEnabled());
    }

    public function testTheMasterSwitchOverridesTheAIFeatures(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'enabled' => '0',
                'agent' => ['enabled' => '1'],
                'mediaLocation' => ['enabled' => '1'],
            ],
        ]);

        $this->assertFalse($settings->isAIChatEnabled());
        $this->assertFalse($settings->isAIMediaLocationSuggestionEnabled());
    }

    public function testItDisablesPhotoLocationSuggestionsForAnUnsupportedProvider(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'enabled' => true,
                'provider' => 'deepseek',
                'configuration' => ['model' => 'cool-model'],
                'mediaLocation' => ['enabled' => '1'],
            ],
        ]);

        $this->assertTrue($settings->isAIChatEnabled());
        $this->assertFalse($settings->isAIMediaLocationSuggestionEnabled());
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('provideInvalidAIConfig')]
    public function testItGuardsValidAIConfiguration(array $config, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(new InvalidAIConfiguration($expectedExceptionMessage));

        AISettings::fromArray(['ai' => [
            'enabled' => true,
            ...$config,
        ]]);
    }

    public function testItGuardsFilledOutAIApiKey(): void
    {
        $_SERVER['AI_API_KEY'] = '';
        $this->expectExceptionObject(new InvalidAIConfiguration('API key cannot be empty'));

        AISettings::fromArray([
            'ai' => [
                'enabled' => true,
                'provider' => 'openAI',
                'configuration' => ['model' => 'cool-model'],
            ],
        ]);
    }

    public function testItGuardsAValidOllamaUrl(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Invalid url "dreeve-ollama:11434/api"'));

        AISettings::fromArray(['ai' => [
            'enabled' => true,
            'provider' => 'ollama',
            'configuration' => [
                'url' => 'dreeve-ollama:11434/api',
                'model' => 'model',
            ],
        ]]);
    }

    public function testItBuildsChatCommands(): void
    {
        $settings = AISettings::fromArray([
            'ai' => [
                'agent' => [
                    'commands' => [
                        ['command' => 'ftp', 'message' => 'What is my FTP?'],
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            ['/ftp' => 'What is my FTP?'],
            $settings->getChatCommands()->jsonSerialize(),
        );
    }

    public function testItThrowsForAnInvalidChatCommand(): void
    {
        $this->expectExceptionObject(new InvalidChatCommandsConfig('commands must not start with a slash. (/ftp)'));

        AISettings::fromArray([
            'ai' => [
                'agent' => [
                    'commands' => [
                        ['command' => '/ftp', 'message' => 'What is my FTP?'],
                    ],
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidAIConfig(): iterable
    {
        yield 'Empty provider name' => [
            [],
            'Provider cannot be empty',
        ];

        yield 'Unsupported provider' => [
            [
                'provider' => 'unknown',
                'configuration' => [
                    'model' => 'lol',
                ],
            ],
            'AI provider "unknown" is not supported',
        ];

        yield 'Empty provider config' => [
            [
                'provider' => 'anthropic',
            ],
            'Config cannot be empty',
        ];

        yield 'Invalid configuration missing model' => [
            [
                'provider' => 'anthropic',
                'configuration' => [
                    'key' => 'lol',
                ],
            ],
            'Model cannot be empty',
        ];

        yield 'Invalid configuration missing url' => [
            [
                'provider' => 'ollama',
                'configuration' => [
                    'model' => 'lol',
                ],
            ],
            'Url cannot be empty',
        ];

        yield 'Invalid configuration missing baseUri' => [
            [
                'provider' => 'openAILike',
                'configuration' => [
                    'model' => 'lol',
                    'key' => 'key',
                ],
            ],
            'BaseUri cannot be empty',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalAIApiKey = $_SERVER['AI_API_KEY'];
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_SERVER['AI_API_KEY'] = $this->originalAIApiKey;
    }
}
