<?php

declare(strict_types=1);

namespace App\Infrastructure\CQRS\Command\Bus;

use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\CQRS\HandlerBuilder;
use App\Infrastructure\CQRS\HandlerBuilderType;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\Handler\HandlersLocatorInterface;

#[AsDecorator('command.bus.messenger.handlers_locator')]
final readonly class CommandHandlersLocator implements HandlersLocatorInterface
{
    private HandlersLocatorInterface $handlersLocator;

    /**
     * @param iterable<CommandHandler> $commandHandlers
     */
    public function __construct(
        #[AutowireIterator('app.command_handler')]
        iterable $commandHandlers,
    ) {
        $this->handlersLocator = new HandlersLocator(
            new HandlerBuilder(HandlerBuilderType::COMMAND_HANDLER)
                ->fromCallables($commandHandlers),
        );
    }

    public function getHandlers(Envelope $envelope): iterable
    {
        return $this->handlersLocator->getHandlers($envelope);
    }
}
