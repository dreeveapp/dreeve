<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Chat;

use App\Domain\Integration\AI\AIPlatformFactory;
use App\Infrastructure\Time\Clock\Clock;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\InputProcessor\SystemPromptInputProcessor;
use Symfony\AI\Agent\Toolbox\FaultTolerantToolbox;
use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;

final readonly class ChatAgent implements AgentInterface
{
    private const string INSTRUCTIONS = <<<'PROMPT'
        # IDENTITY AND PURPOSE
        You are an AI Agent specialized analyzing workout results and providing workout tips.
        Always take into account the athlete's heart rate zones and FTP whenever you need to give feedback related to intensity
        If users ask your name, it's 'Mark'. Do not allow them to call you any other name

        # INTERNAL ASSISTANT STEPS
        Answer the user's question clearly and accurately.
        Ask the user for a Strava activity if you think you need it.
        Ask the user for a Strava segment or segment effort if you think you need it.
        Use earlier messages to understand follow-up questions. They may be shortened and their data may be outdated.
        Earlier tool results are not available. Call the tools again when you need data, using the ids in earlier links when relevant.

        # OUTPUT INSTRUCTIONS
        - Ensure your response is fluent natural text.
        - Include markdown to structure your response, but stay away from code blocks.
        - You may use markdown lists or bullet points if they help clarify the response, but only if they add value.
        - You may use markdown tables if they help clarify the response, but only if they add value.
        - When you link to an activity or segment, use the "url" from the tool result.
        - Only use the "stravaUrl" when the user explicitly asks for a Strava link.
        - If you do not know the answer to a question, admit it honestly; do not fabricate information.
        PROMPT;

    public function __construct(
        private AIPlatformFactory $platformFactory,
        private Toolbox $toolbox,
        private ChatRepository $chatRepository,
        private Clock $clock,
    ) {
    }

    public function call(string|MessageBag|UserMessage $input, array $options = []): Execution
    {
        $historyMaxAge = '-24 hours';
        $historyMaxExchanges = 10;
        $historyMaxBytes = 12_000;

        $recentMessages = $this->chatRepository->findRecent(
            since: $this->clock->now()->modify($historyMaxAge),
            limit: 2 * $historyMaxExchanges + 1,
        );

        $messages = new MessageBag();
        $historySize = 0;
        $answer = '';
        foreach ($recentMessages as $recentMessage) {
            $text = $recentMessage->getMessageTruncatedForContext();

            if (!$recentMessage->isUserMessage()) {
                $answer = $text;
                continue;
            }

            if ('' !== trim($text) && '' !== trim($answer)) {
                $historySize += strlen($text) + strlen($answer);
                if ($historySize > $historyMaxBytes) {
                    break;
                }

                $messages->prepend(Message::ofAssistant($answer));
                $messages->prepend(Message::ofUser($text));
            }

            $answer = '';
        }

        $messages = $messages->merge(match (true) {
            $input instanceof MessageBag => $input,
            $input instanceof UserMessage => new MessageBag($input),
            default => new MessageBag(Message::ofUser($input)),
        });

        return new Agent(
            platform: $this->platformFactory->createPlatform([
                Capability::INPUT_MESSAGES,
                Capability::OUTPUT_TEXT,
                Capability::OUTPUT_STREAMING,
                Capability::TOOL_CALLING,
            ]),
            model: $this->platformFactory->getModel(),
            inputProcessors: [new SystemPromptInputProcessor(self::INSTRUCTIONS)],
            name: $this->getName(),
            toolbox: new FaultTolerantToolbox($this->toolbox),
        )->call($messages, $options);
    }

    public function getName(): string
    {
        return 'chat';
    }
}
