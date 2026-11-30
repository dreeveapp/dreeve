<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Chat;

use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Repository\DbalRepository;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\AI\Platform\Message\Role;

final readonly class DbalChatRepository extends DbalRepository implements ChatRepository
{
    public function __construct(
        Connection $connection,
        private Clock $clock,
        private SettingsRepository $settingsRepository,
    ) {
        parent::__construct($connection);
    }

    public function add(ChatMessage $message): void
    {
        $sql = 'INSERT INTO ChatMessage (messageId, message, messageRole, `on`) 
                VALUES (:messageId, :message, :messageRole, :on)';

        $this->connection->executeStatement($sql, [
            'messageId' => $message->getMessageId(),
            'message' => $message->getMessage(),
            'messageRole' => $message->getMessageRole()->value,
            'on' => $message->getOn(),
        ]);
    }

    public function findAll(): array
    {
        return $this->hydrateAll(
            $this->connection->executeQuery('SELECT * FROM ChatMessage ORDER BY `on` ASC, rowid ASC')
                ->fetchAllAssociative()
        );
    }

    public function findRecent(SerializableDateTime $since, int $limit): array
    {
        $sql = 'SELECT * FROM ChatMessage
                WHERE `on` >= :since
                ORDER BY `on` DESC, rowid DESC
                LIMIT :limit';

        return $this->hydrateAll(
            $this->connection->executeQuery(
                $sql,
                [
                    'since' => $since,
                    'limit' => $limit,
                ],
                ['limit' => ParameterType::INTEGER],
            )->fetchAllAssociative()
        );
    }

    public function clear(): void
    {
        $this->connection->executeStatement('DELETE FROM ChatMessage');
    }

    public function buildMessage(string $message, Role $messageRole): ChatMessage
    {
        $general = $this->settingsRepository->general();

        return new ChatMessage(
            messageId: ChatMessageId::random(),
            message: $message,
            messageRole: $messageRole,
            on: $this->clock->now()
        )->withUserProfilePictureUrl($general->getProfilePictureUrl())
            ->withFirstLetterOfFirstName(substr((string) $general->getAthlete()->getName(), 0, 1));
    }

    /**
     * @param array<int, array<string, mixed>> $results
     *
     * @return ChatMessage[]
     */
    private function hydrateAll(array $results): array
    {
        $general = $this->settingsRepository->general();

        $messages = [];
        foreach ($results as $result) {
            $messages[] = new ChatMessage(
                messageId: ChatMessageId::fromString($result['messageId']),
                message: (string) $result['message'],
                messageRole: Role::from($result['messageRole']),
                on: SerializableDateTime::fromString($result['on']),
            )->withUserProfilePictureUrl($general->getProfilePictureUrl())
                ->withFirstLetterOfFirstName($general->getAthlete()->getFirstLetterOfFirstName());
        }

        return $messages;
    }
}
