<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Chat;

use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\AI\Platform\Message\Role;

interface ChatRepository
{
    public function add(ChatMessage $message): void;

    /**
     * @return ChatMessage[]
     */
    public function findAll(): array;

    /**
     * @return ChatMessage[]
     */
    public function findRecent(SerializableDateTime $since, int $limit): array;

    public function clear(): void;

    public function buildMessage(string $message, Role $messageRole): ChatMessage;
}
