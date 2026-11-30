<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Chat;

use App\Infrastructure\Time\Clock\Clock;
use Symfony\AI\Agent\Input;
use Symfony\AI\Agent\InputProcessorInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

final readonly class ChatHistoryInputProcessor implements InputProcessorInterface
{
    private const int HISTORY_MAX_BYTES = 12_000;

    public function __construct(
        private ChatRepository $chatRepository,
        private Clock $clock,
    ) {
    }

    public function processInput(Input $input): void
    {
        $recentMessages = $this->chatRepository->findRecent(
            since: $this->clock->now()->modify('-24 hours'),
            limit: 21, // 10 exchanges (user + assistant message) + the current question.
        );

        $history = new MessageBag();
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
                if ($historySize > self::HISTORY_MAX_BYTES) {
                    break;
                }

                $history->prepend(Message::ofAssistant($answer));
                $history->prepend(Message::ofUser($text));
            }

            $answer = '';
        }

        $input->setMessageBag($history->merge($input->getMessageBag()));
    }
}
