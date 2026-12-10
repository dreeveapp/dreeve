<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\DependencyInjection\CQRS;

use App\Infrastructure\CQRS\CanNotRegisterCQRSHandler;
use App\Infrastructure\DependencyInjection\CQRS\RegisterCQRSHandlersPass;
use App\Tests\Infrastructure\CQRS\Command\Bus\CommandHandlers\RunSomething;
use App\Tests\Infrastructure\CQRS\Command\Bus\CommandHandlers\RunSomethingCommandHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunAnOperation\RunAnOperation;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunAnOperation\RunAnOperationCommandHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunAnOperationCommand\RunAnOperationCommandCommandHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunOperationWithInvalidNameHandler;
use App\Tests\Infrastructure\CQRS\Command\Bus\RunOperationWithoutACommandCommandHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomething;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomething\FindSomethingQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingQuery\FindSomethingQueryQueryHandler;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingWithInvalidNameQuery;
use App\Tests\Infrastructure\CQRS\Query\Bus\FindSomethingWithoutQuery\FindSomethingWithoutQueryQueryHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class RegisterCQRSHandlersPassTest extends TestCase
{
    public function testItTagsHandlersForMessenger(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('query_handler.class', FindSomethingQueryHandler::class);
        $container->register(RunAnOperationCommandHandler::class, RunAnOperationCommandHandler::class)->addTag('app.command_handler');
        $container->register(RunSomethingCommandHandler::class, RunSomethingCommandHandler::class)->addTag('app.command_handler');
        $container->register(FindSomethingQueryHandler::class, '%query_handler.class%')->addTag('app.query_handler');

        new RegisterCQRSHandlersPass()->process($container);

        $this->assertSame(
            [['handles' => RunAnOperation::class, 'method' => 'handle', 'bus' => 'command.bus']],
            $container->getDefinition(RunAnOperationCommandHandler::class)->getTag('messenger.message_handler'),
        );
        $this->assertSame(
            [['handles' => RunSomething::class, 'method' => 'handle', 'bus' => 'command.bus']],
            $container->getDefinition(RunSomethingCommandHandler::class)->getTag('messenger.message_handler'),
        );
        $this->assertSame(
            [['handles' => FindSomething::class, 'method' => 'handle', 'bus' => 'query.bus']],
            $container->getDefinition(FindSomethingQueryHandler::class)->getTag('messenger.message_handler'),
        );
    }

    #[DataProvider('provideInvalidHandlers')]
    public function testItRejectsInvalidHandlerNames(string $handlerClass, string $tag, string $expectedMessage): void
    {
        $container = new ContainerBuilder();
        $container->register($handlerClass, $handlerClass)->addTag($tag);

        $this->expectExceptionObject(new CanNotRegisterCQRSHandler($expectedMessage));

        new RegisterCQRSHandlersPass()->process($container);
    }

    /**
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function provideInvalidHandlers(): iterable
    {
        yield 'command handler without command' => [
            RunOperationWithoutACommandCommandHandler::class,
            'app.command_handler',
            'No corresponding object for CommandHandler "App\\Tests\\Infrastructure\\CQRS\\Command\\Bus\\RunOperationWithoutACommandCommandHandler" found. Expected namespace: App\\Tests\\Infrastructure\\CQRS\\Command\\Bus\\RunOperationWithoutACommand',
        ];
        yield 'command ending with Command' => [
            RunAnOperationCommandCommandHandler::class,
            'app.command_handler',
            'Object name cannot end with "Command"',
        ];
        yield 'command handler with invalid name' => [
            RunOperationWithInvalidNameHandler::class,
            'app.command_handler',
            'Fqcn "App\\Tests\\Infrastructure\\CQRS\\Command\\Bus\\RunOperationWithInvalidNameHandler" does not end with "CommandHandler"',
        ];
        yield 'query handler without query' => [
            FindSomethingWithoutQueryQueryHandler::class,
            'app.query_handler',
            'No corresponding object for QueryHandler "App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithoutQuery\\FindSomethingWithoutQueryQueryHandler" found. Expected namespace: App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithoutQuery\\FindSomethingWithoutQuery',
        ];
        yield 'query ending with Query' => [
            FindSomethingQueryQueryHandler::class,
            'app.query_handler',
            'Object name cannot end with "Query"',
        ];
        yield 'query handler with invalid name' => [
            FindSomethingWithInvalidNameQuery::class,
            'app.query_handler',
            'Fqcn "App\\Tests\\Infrastructure\\CQRS\\Query\\Bus\\FindSomethingWithInvalidNameQuery" does not end with "QueryHandler"',
        ];
    }
}
