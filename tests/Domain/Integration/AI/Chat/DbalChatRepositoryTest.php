<?php

declare(strict_types=1);

namespace App\Tests\Domain\Integration\AI\Chat;

use App\Domain\Integration\AI\Chat\ChatMessage;
use App\Domain\Integration\AI\Chat\ChatMessageId;
use App\Domain\Integration\AI\Chat\ChatRepository;
use App\Domain\Integration\AI\Chat\DbalChatRepository;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Time\Clock\PausedClock;
use Symfony\AI\Platform\Message\Role;

class DbalChatRepositoryTest extends ContainerTestCase
{
    private ChatRepository $chatRepository;

    public function testAddAndGetHistory(): void
    {
        $this->chatRepository->add(
            ChatMessageBuilder::fromDefaults()
                ->withMessageId(ChatMessageId::fromUnprefixed('test'))
                ->withMessage('User Message')
                ->withMessageRole(Role::User)
                ->withFirstLetterOfFirstName('R')
                ->build()
        );

        $this->chatRepository->add(
            ChatMessageBuilder::fromDefaults()
                ->withMessageId(ChatMessageId::fromUnprefixed('test-2'))
                ->withMessage('Assistant Message')
                ->withMessageRole(Role::Assistant)
                ->withFirstLetterOfFirstName('R')
                ->build()
        );

        $this->assertEquals(
            [
                ChatMessageBuilder::fromDefaults()
                    ->withMessageId(ChatMessageId::fromUnprefixed('test'))
                    ->withMessage('User Message')
                    ->withMessageRole(Role::User)
                    ->withFirstLetterOfFirstName('R')
                    ->build(),
                ChatMessageBuilder::fromDefaults()
                    ->withMessageId(ChatMessageId::fromUnprefixed('test-2'))
                    ->withMessage('Assistant Message')
                    ->withMessageRole(Role::Assistant)
                    ->withFirstLetterOfFirstName('R')
                    ->build(),
            ],
            $this->chatRepository->findAll()
        );

        $this->chatRepository->clear();
        $this->assertEmpty($this->chatRepository->findAll());
    }

    public function testFindRecent(): void
    {
        foreach ([
            'z-same-second-first' => '2025-01-02 12:00:00',
            'a-same-second-second' => '2025-01-02 12:00:00',
            'm-same-second-third' => '2025-01-02 12:00:00',
            'just-too-old' => '2025-01-01 11:59:59',
            'exactly-24-hours-old' => '2025-01-01 12:00:00',
        ] as $messageId => $on) {
            $this->chatRepository->add(
                ChatMessageBuilder::fromDefaults()
                    ->withMessageId(ChatMessageId::fromUnprefixed($messageId))
                    ->withOn(SerializableDateTime::fromString($on))
                    ->build()
            );
        }

        $since = SerializableDateTime::fromString('2025-01-01 12:00:00');

        $this->assertEquals(
            [
                ChatMessageId::fromUnprefixed('m-same-second-third'),
                ChatMessageId::fromUnprefixed('a-same-second-second'),
                ChatMessageId::fromUnprefixed('z-same-second-first'),
                ChatMessageId::fromUnprefixed('exactly-24-hours-old'),
            ],
            array_map(
                static fn (ChatMessage $message): ChatMessageId => $message->getMessageId(),
                $this->chatRepository->findRecent(
                    since: $since,
                    limit: 10,
                ),
            )
        );
        $this->assertEquals(
            [
                ChatMessageId::fromUnprefixed('m-same-second-third'),
                ChatMessageId::fromUnprefixed('a-same-second-second'),
            ],
            array_map(
                static fn (ChatMessage $message): ChatMessageId => $message->getMessageId(),
                $this->chatRepository->findRecent(
                    since: $since,
                    limit: 2,
                ),
            )
        );
        $this->assertEquals(
            [
                ChatMessageId::fromUnprefixed('just-too-old'),
                ChatMessageId::fromUnprefixed('exactly-24-hours-old'),
                ChatMessageId::fromUnprefixed('z-same-second-first'),
                ChatMessageId::fromUnprefixed('a-same-second-second'),
                ChatMessageId::fromUnprefixed('m-same-second-third'),
            ],
            array_map(
                static fn (ChatMessage $message): ChatMessageId => $message->getMessageId(),
                $this->chatRepository->findAll(),
            )
        );
    }

    public function testCreate(): void
    {
        $message = $this->chatRepository->buildMessage('The message', Role::User);
        $this->assertEquals(
            'The message',
            $message->getMessage(),
        );
        $this->assertEquals(
            Role::User,
            $message->getMessageRole(),
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->chatRepository = new DbalChatRepository(
            $this->getConnection(),
            PausedClock::on(SerializableDateTime::fromString('2019-08-14')),
            $this->getContainer()->get(SettingsRepository::class),
        );
    }
}
