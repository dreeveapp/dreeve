<?php

declare(strict_types=1);

namespace App\Tests\Domain\Integration\AI\Chat;

use App\Domain\Integration\AI\AIPlatformFactory;
use App\Domain\Integration\AI\Chat\ChatAgent;
use App\Domain\Integration\AI\Chat\ChatHistoryInputProcessor;
use App\Domain\Integration\AI\Chat\ChatRepository;
use App\Domain\Integration\AI\Chat\Toolbox;
use App\Domain\Settings\AISettings;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\Role;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ChatAgentTest extends TestCase
{
    private ?string $originalAIApiKey = null;
    private MockResponse $response;
    private AIPlatformFactory $platformFactory;

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $expectedRequest
     */
    #[DataProvider('provideProviders')]
    public function testItCallsTheConfiguredProvider(array $config, array $expectedRequest): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            if (str_ends_with($url, '/api/show')) {
                return new MockResponse('{"capabilities":["completion","tools"]}');
            }

            $body = json_decode($options['body'], true);
            $requests[] = array_filter([
                'url' => $url,
                'model' => $body['model'] ?? null,
                'max_tokens' => $body['max_tokens'] ?? null,
            ]);

            return new MockResponse('{}', ['http_code' => 500]);
        });

        $settingsRepository = $this->createStub(SettingsRepository::class);
        $settingsRepository->method('ai')->willReturn(AISettings::fromArray(['ai' => [
            'enabled' => true,
            ...$config,
        ]]));

        try {
            new ChatAgent(
                platformFactory: new AIPlatformFactory(
                    settingsRepository: $settingsRepository,
                    httpClient: $httpClient,
                ),
                toolbox: new Toolbox([]),
                chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                    chatRepository: $this->createStub(ChatRepository::class),
                    clock: PausedClock::fromString('2025-01-02 12:00:00'),
                ),
            )->call('Hi')->getResult();
        } catch (ExceptionInterface) {
        }

        $this->assertSame([$expectedRequest], $requests);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function provideProviders(): iterable
    {
        yield 'anthropic' => [
            ['provider' => 'anthropic', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.anthropic.com/v1/messages', 'model' => 'model', 'max_tokens' => 8192],
        ];
        yield 'azureOpenAI' => [
            ['provider' => 'azureOpenAI', 'configuration' => ['model' => 'model', 'endpoint' => 'https://my-resource.openai.azure.com/']],
            ['url' => 'https://my-resource.openai.azure.com/openai/v1/responses', 'model' => 'model'],
        ];
        yield 'deepseek' => [
            ['provider' => 'deepseek', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.deepseek.com/chat/completions', 'model' => 'model'],
        ];
        yield 'gemini' => [
            ['provider' => 'gemini', 'configuration' => ['model' => 'model']],
            ['url' => 'https://generativelanguage.googleapis.com/v1beta/models/model:generateContent'],
        ];
        yield 'grok' => [
            ['provider' => 'grok', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.x.ai/v1/chat/completions', 'model' => 'model'],
        ];
        yield 'huggingFace' => [
            ['provider' => 'huggingFace', 'configuration' => ['model' => 'model']],
            ['url' => 'https://router.huggingface.co/v1/chat/completions', 'model' => 'model'],
        ];
        yield 'ollama' => [
            ['provider' => 'ollama', 'configuration' => ['model' => 'model', 'url' => 'http://dreeve-ollama:11434/api/']],
            ['url' => 'http://dreeve-ollama:11434/api/chat', 'model' => 'model'],
        ];
        yield 'openAI' => [
            ['provider' => 'openAI', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.openai.com/v1/responses', 'model' => 'model'],
        ];
        yield 'openAILike' => [
            ['provider' => 'openAILike', 'configuration' => ['model' => 'model', 'baseUri' => 'https://openrouter.ai/api/v1']],
            ['url' => 'https://openrouter.ai/api/v1/chat/completions', 'model' => 'model'],
        ];
        yield 'openAIResponses' => [
            ['provider' => 'openAIResponses', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.openai.com/v1/responses', 'model' => 'model'],
        ];
        yield 'mistral' => [
            ['provider' => 'mistral', 'configuration' => ['model' => 'model']],
            ['url' => 'https://api.mistral.ai/v1/chat/completions', 'model' => 'model'],
        ];
    }

    public function testItSendsEarlierExchangesInOrderAndTheCurrentQuestionOnce(): void
    {
        $chatRepository = $this->createStub(ChatRepository::class);
        $chatRepository->method('findRecent')->willReturn([
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Current question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage('Second answer')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Second question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage('First answer')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('First question')->build(),
        ]);

        new ChatAgent(
            platformFactory: $this->platformFactory,
            toolbox: new Toolbox([]),
            chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                chatRepository: $chatRepository,
                clock: PausedClock::fromString('2025-01-02 12:00:00'),
            ),
        )->call(Message::ofUser('Current question'))->getResult();

        $this->assertSame(
            [
                ['role' => 'user', 'content' => 'First question'],
                ['role' => 'assistant', 'content' => 'First answer'],
                ['role' => 'user', 'content' => 'Second question'],
                ['role' => 'assistant', 'content' => 'Second answer'],
                ['role' => 'user', 'content' => 'Current question'],
            ],
            array_slice(json_decode($this->response->getRequestOptions()['body'], true)['messages'], 1),
        );
    }

    public function testItLeavesOutUnansweredQuestionsAndEmptyAnswers(): void
    {
        $chatRepository = $this->createStub(ChatRepository::class);
        $chatRepository->method('findRecent')->willReturn([
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Current question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Unanswered question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage(" \n")->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Question with an empty answer')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage('Answer')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Answered question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Older unanswered question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage('Answer without a question')->build(),
        ]);

        new ChatAgent(
            platformFactory: $this->platformFactory,
            toolbox: new Toolbox([]),
            chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                chatRepository: $chatRepository,
                clock: PausedClock::fromString('2025-01-02 12:00:00'),
            ),
        )->call('Current question')->getResult();

        $this->assertSame(
            [
                ['role' => 'user', 'content' => 'Answered question'],
                ['role' => 'assistant', 'content' => 'Answer'],
                ['role' => 'user', 'content' => 'Current question'],
            ],
            array_slice(json_decode($this->response->getRequestOptions()['body'], true)['messages'], 1),
        );
    }

    public function testItShortensLongMultibyteMessages(): void
    {
        $chatRepository = $this->createStub(ChatRepository::class);
        $chatRepository->method('findRecent')->willReturn([
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Current question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage(str_repeat('汉', 5_000))->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage(str_repeat('é', 5_000))->build(),
        ]);

        new ChatAgent(
            platformFactory: $this->platformFactory,
            toolbox: new Toolbox([]),
            chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                chatRepository: $chatRepository,
                clock: PausedClock::fromString('2025-01-02 12:00:00'),
            ),
        )->call('Current question')->getResult();

        $this->assertSame(
            [
                ['role' => 'user', 'content' => str_repeat('é', 2_000)],
                ['role' => 'assistant', 'content' => str_repeat('汉', 1_333)],
                ['role' => 'user', 'content' => 'Current question'],
            ],
            array_slice(json_decode($this->response->getRequestOptions()['body'], true)['messages'], 1),
        );
    }

    public function testItStopsAtTheFirstExchangeThatDoesNotFit(): void
    {
        $chatRepository = $this->createStub(ChatRepository::class);
        $chatRepository->method('findRecent')->willReturn([
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Current question')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage(str_repeat('a', 4_000))->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage(str_repeat('b', 4_000))->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage(str_repeat('c', 4_000))->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('d')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::Assistant)->withMessage('Short answer')->build(),
            ChatMessageBuilder::fromDefaults()->withMessageRole(Role::User)->withMessage('Short question')->build(),
        ]);

        new ChatAgent(
            platformFactory: $this->platformFactory,
            toolbox: new Toolbox([]),
            chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                chatRepository: $chatRepository,
                clock: PausedClock::fromString('2025-01-02 12:00:00'),
            ),
        )->call('Current question')->getResult();

        $this->assertSame(
            [
                ['role' => 'user', 'content' => str_repeat('b', 4_000)],
                ['role' => 'assistant', 'content' => str_repeat('a', 4_000)],
                ['role' => 'user', 'content' => 'Current question'],
            ],
            array_slice(json_decode($this->response->getRequestOptions()['body'], true)['messages'], 1),
        );
    }

    public function testItOnlyRequestsRecentMessages(): void
    {
        $chatRepository = $this->createMock(ChatRepository::class);
        $chatRepository
            ->expects($this->once())
            ->method('findRecent')
            ->with(SerializableDateTime::fromString('2025-01-01 12:00:00'), 21)
            ->willReturn([]);

        new ChatAgent(
            platformFactory: $this->platformFactory,
            toolbox: new Toolbox([]),
            chatHistoryInputProcessor: new ChatHistoryInputProcessor(
                chatRepository: $chatRepository,
                clock: PausedClock::fromString('2025-01-02 12:00:00'),
            ),
        )->call(new MessageBag(Message::ofUser('Current question')))->getResult();

        $this->assertSame(
            [
                ['role' => 'user', 'content' => 'Current question'],
            ],
            array_slice(json_decode($this->response->getRequestOptions()['body'], true)['messages'], 1),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalAIApiKey = $_SERVER['AI_API_KEY'];
        $_SERVER['AI_API_KEY'] = 'sk-key';

        $settingsRepository = $this->createStub(SettingsRepository::class);
        $settingsRepository->method('ai')->willReturn(AISettings::fromArray(['ai' => [
            'enabled' => true,
            'provider' => 'deepseek',
            'configuration' => ['model' => 'model'],
        ]]));

        $this->response = new MockResponse('{"choices":[{"message":{"role":"assistant","content":"Answer"},"finish_reason":"stop"}]}');
        $this->platformFactory = new AIPlatformFactory(
            settingsRepository: $settingsRepository,
            httpClient: new MockHttpClient($this->response),
        );
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_SERVER['AI_API_KEY'] = $this->originalAIApiKey;
    }
}
