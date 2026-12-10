<?php

declare(strict_types=1);

namespace App\Tests\Console\Notification;

use App\Application\AppVersion;
use App\Console\Notification\AppUpdateAvailableNotificationConsoleCommand;
use App\Domain\Integration\GitHub\GitHub;
use App\Domain\Integration\Notification\SendNotification\SendNotification;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\String\Url;
use App\Tests\Console\ConsoleCommandTestCase;
use App\Tests\Infrastructure\CQRS\Command\Bus\SpyCommandBus;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class AppUpdateAvailableNotificationConsoleCommandTest extends ConsoleCommandTestCase
{
    private AppUpdateAvailableNotificationConsoleCommand $command;
    private SpyCommandBus $commandBus;

    public function testExecute(): void
    {
        $this->command = new AppUpdateAvailableNotificationConsoleCommand(
            new GitHub(new MockHttpClient(
                responseFactory: fn (string $method, string $url): MockResponse => match ([$method, $url]) {
                    ['GET', 'https://api.github.com/repos/dreeveapp/dreeve/releases/latest'] => new MockResponse(Json::encode(['name' => 'v3.8.0'])),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            )),
            $this->commandBus,
        );

        $command = $this->getCommandInApplication('app:notification:app-update-available');
        $commandTester = new CommandTester($command);
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertEquals(
            [new SendNotification(
                title: 'New app version available',
                message: "We have been busy, v3.8.0 is finally out! Go see what's new.",
                tags: ['partying_face'],
                actionUrl: Url::fromString('https://github.com/dreeveapp/dreeve/releases'),
            )],
            $this->commandBus->getDispatchedCommands(),
        );
    }

    public function testExecuteWhenSameVersions(): void
    {
        $this->command = new AppUpdateAvailableNotificationConsoleCommand(
            new GitHub(new MockHttpClient(
                responseFactory: fn (string $method, string $url): MockResponse => match ([$method, $url]) {
                    ['GET', 'https://api.github.com/repos/dreeveapp/dreeve/releases/latest'] => new MockResponse(Json::encode(['name' => AppVersion::getSemanticVersion()])),
                    default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
                },
            )),
            $this->commandBus,
        );

        $command = $this->getCommandInApplication('app:notification:app-update-available');
        $commandTester = new CommandTester($command);
        $commandTester->execute(['command' => $command->getName()]);

        $this->assertEmpty($this->commandBus->getDispatchedCommands());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->commandBus = new SpyCommandBus();
    }

    protected function getConsoleCommand(): Command
    {
        return $this->command;
    }
}
