<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\CQRS\Query\Bus;

use App\Infrastructure\CQRS\Query\Bus\MessengerQueryBus;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomething;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomethingQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomethingResponse;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingThrowHandlerFailedException\FindSomethingThrowHandlerFailedException;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingThrowHandlerFailedException\FindSomethingThrowHandlerFailedExceptionQueryHandler;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

class MessengerQueryBusTest extends ContainerTestCase
{
    public function testAsk(): void
    {
        $queryBus = new MessengerQueryBus(
            new MessageBus([
                new HandleMessageMiddleware(
                    new HandlersLocator([
                        FindSomething::class => [new FindSomethingQueryHandler()->handle(...)],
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
                    new HandlersLocator([
                        FindSomethingThrowHandlerFailedException::class => [new FindSomethingThrowHandlerFailedExceptionQueryHandler()->handle(...)],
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
}
