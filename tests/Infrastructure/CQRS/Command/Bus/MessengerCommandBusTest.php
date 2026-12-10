<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\CQRS\Command\Bus;

use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Bus\MessengerCommandBus;
use App\Infrastructure\CQRS\Command\Bus\TransactionalCommandMiddleware;
use App\Infrastructure\Serialization\Input;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunAnOperation\RunAnOperation;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunAnOperation\RunAnOperationCommandHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\StoreAValueAndFail\StoreAValueAndFail;
use App\Tests\Infrastructure\CQRS\Command\Bus\StoreAValueAndFail\StoreAValueAndFailCommandHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\StoreAValueAndFailFromPayload\StoreAValueAndFailFromPayload;
use App\Tests\Infrastructure\CQRS\Command\Bus\StoreAValueAndFailFromPayload\StoreAValueAndFailFromPayloadCommandHandler;
use Symfony\Component\Messenger\Exception\NoHandlerForMessageException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

class MessengerCommandBusTest extends ContainerTestCase
{
    public function testDispatch(): void
    {
        $commandBus = new MessengerCommandBus(
            new MessageBus([
                new HandleMessageMiddleware(
                    new HandlersLocator([
                        RunAnOperation::class => [new RunAnOperationCommandHandler()->handle(...)],
                    ]),
                ),
            ]),
        );

        $this->expectExceptionObject(new \RuntimeException('This is a test command and it is called'));

        $commandBus->dispatch(new RunAnOperation('test'));
    }

    public function testDispatchWhenNotRegistered(): void
    {
        $this->expectExceptionObject(new NoHandlerForMessageException(RunAnOperation::class));

        $this->getContainer()->get(CommandBus::class)->dispatch(new RunAnOperation('test'));
    }

    public function testItRollsBackAFailingCommandThatWasDeserializedFromAPayload(): void
    {
        $commandBus = new MessengerCommandBus(
            new MessageBus([
                new TransactionalCommandMiddleware($this->getConnection()),
                new HandleMessageMiddleware(
                    new HandlersLocator([
                        StoreAValueAndFailFromPayload::class => [new StoreAValueAndFailFromPayloadCommandHandler($this->getConnection())->handle(...)],
                    ]),
                ),
            ]),
        );

        try {
            $commandBus->dispatch(StoreAValueAndFailFromPayload::fromPayload(Input::from([])));
            $this->fail('The command should have failed');
        } catch (\RuntimeException $e) {
            $this->assertSame('Storing a value failed', $e->getMessage());
        }

        $this->assertFalse(
            $this->getConnection()->executeQuery('SELECT value FROM KeyValue WHERE "key" = :key', ['key' => 'stored'])->fetchOne()
        );
    }

    public function testItKeepsWhatAFailingInternalCommandAlreadyStored(): void
    {
        $commandBus = new MessengerCommandBus(
            new MessageBus([
                new TransactionalCommandMiddleware($this->getConnection()),
                new HandleMessageMiddleware(
                    new HandlersLocator([
                        StoreAValueAndFail::class => [new StoreAValueAndFailCommandHandler($this->getConnection())->handle(...)],
                    ]),
                ),
            ]),
        );

        try {
            $commandBus->dispatch(new StoreAValueAndFail());
            $this->fail('The command should have failed');
        } catch (\RuntimeException $e) {
            $this->assertSame('Storing a value failed', $e->getMessage());
        }

        $this->assertSame(
            'value',
            $this->getConnection()->executeQuery('SELECT value FROM KeyValue WHERE "key" = :key', ['key' => 'stored'])->fetchOne()
        );
    }
}
