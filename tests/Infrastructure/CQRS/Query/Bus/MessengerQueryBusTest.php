<?php

namespace App\Tests\Infrastructure\CQRS\Query\Bus;

use App\Infrastructure\CQRS\CanNotRegisterCQRSHandler;
use App\Infrastructure\CQRS\Query\Bus\MessengerQueryBus;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\CQRS\Query\Bus\QueryHandlersLocator;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomething;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomethingQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomethingResponse;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingQuery\FindSomethingQueryQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingThrowHandlerFailedException\FindSomethingThrowHandlerFailedException;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingThrowHandlerFailedException\FindSomethingThrowHandlerFailedExceptionQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingWithoutQuery\FindSomethingWithoutQueryQueryHandler;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

class MessengerQueryBusTest extends ContainerTestCase
{
    public function testAsk(): void
    {
        $queryBus = new MessengerQueryBus(
            new MessageBus([
                new HandleMessageMiddleware(
                    new QueryHandlersLocator([
                        new FindSomethingQueryHandler(),
                    ]),
                ),
            ]),
        );

        $this->assertEquals(
            new FindSomethingResponse(),
            $queryBus->ask(new FindSomething()),
        );
    }

    public function testAskWhenHandlerFailedExceptionIsThrown(): void
    {
        $queryBus = new MessengerQueryBus(
            new MessageBus([
                new HandleMessageMiddleware(
                    new QueryHandlersLocator([
                        new FindSomethingThrowHandlerFailedExceptionQueryHandler(),
                    ]),
                ),
            ]),
        );

        $this->expectException(HandlerFailedException::class);

        $queryBus->ask(new FindSomethingThrowHandlerFailedException());
    }

    public function testAskWhenNotRegistered(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('The query has not a valid handler: App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomething\\FindSomething'));

        $this->getContainer()->get(QueryBus::class)->ask(new FindSomething());
    }

    public function testAskWithoutCorrespondingCommand(): void
    {
        $this->expectExceptionObject(new CanNotRegisterCQRSHandler('No corresponding object for QueryHandler "App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithoutQuery\\FindSomethingWithoutQueryQueryHandler" found. Expected namespace: App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithoutQuery\\FindSomethingWithoutQuery'));

        new QueryHandlersLocator([
            new FindSomethingWithoutQueryQueryHandler(),
        ]);
    }

    public function testAskWithInvalidCommandName(): void
    {
        $this->expectExceptionObject(new CanNotRegisterCQRSHandler('Object name cannot end with "Query"'));

        new QueryHandlersLocator([
            new FindSomethingQueryQueryHandler(),
        ]);
    }

    public function testAskWithInvalidCommandHandlerName(): void
    {
        $this->expectExceptionObject(new CanNotRegisterCQRSHandler('Fqcn "App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithInvalidNameQuery" does not end with "QueryHandler"'));

        new QueryHandlersLocator([
            new FindSomethingWithInvalidNameQuery(),
        ]);
    }
}
