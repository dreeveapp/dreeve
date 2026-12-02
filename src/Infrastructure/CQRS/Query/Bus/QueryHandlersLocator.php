<?php

declare(strict_types=1);

namespace App\Infrastructure\CQRS\Query\Bus;

use App\Infrastructure\CQRS\HandlerBuilder;
use App\Infrastructure\CQRS\HandlerBuilderType;
use App\Infrastructure\CQRS\Query\QueryHandler;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\Handler\HandlersLocatorInterface;

#[AsDecorator('query.bus.messenger.handlers_locator')]
final readonly class QueryHandlersLocator implements HandlersLocatorInterface
{
    private HandlersLocatorInterface $handlersLocator;

    /**
     * @param iterable<QueryHandler> $queryHandlers
     */
    public function __construct(
        #[AutowireIterator('app.query_handler')]
        iterable $queryHandlers,
    ) {
        $this->handlersLocator = new HandlersLocator(
            new HandlerBuilder(HandlerBuilderType::QUERY_HANDLER)
                ->fromCallables($queryHandlers),
        );
    }

    public function getHandlers(Envelope $envelope): iterable
    {
        return $this->handlersLocator->getHandlers($envelope);
    }
}
