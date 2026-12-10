<?php

declare(strict_types=1);

namespace App\Tests\Console\Strava;

use App\Application\AppUrl;
use App\Console\Strava\StravaCreateWebhookSubscriptionConsoleCommand;
use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Strava\Strava;
use App\Tests\Console\ConsoleCommandTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class StravaCreateWebhookSubscriptionConsoleCommandTest extends ConsoleCommandTestCase
{
    private StravaCreateWebhookSubscriptionConsoleCommand $stravaCreateWebhookSubscriptionConsoleCommand;
    private LoggerInterface&MockObject $logger;

    public function testExecute(): void
    {
        $this->logger
            ->expects($this->atLeastOnce())
            ->method('info');

        $command = $this->getCommandInApplication('app:strava:webhooks-create');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'command' => $command->getName(),
        ]);

        $display = (string) preg_replace('/\s+/', ' ', $commandTester->getDisplay());
        $this->assertStringContainsString('// Trying to configure Strava webhooks on URL https://localhost/strava/webhook', $display);
        $this->assertStringContainsString('[OK] Webhook subscription created successfully!', $display);
        $this->assertStringContainsString('// The configured callback URL is https://localhost/strava/webhook', $display);
    }

    public function testExecuteWhenNotEnabled(): void
    {
        $this->stravaCreateWebhookSubscriptionConsoleCommand = new StravaCreateWebhookSubscriptionConsoleCommand(
            $this->getContainer()->get(Strava::class),
            $this->settingsWithWebhooks(enabled: false, verifyToken: ''),
            AppUrl::fromString('https://localhost/'),
            $this->logger,
        );

        $this->logger
            ->expects($this->atLeastOnce())
            ->method('info');

        $command = $this->getCommandInApplication('app:strava:webhooks-create');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'command' => $command->getName(),
        ]);

        $this->assertStringContainsString(
            'Webhooks not enabled',
            $commandTester->getDisplay()
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->stravaCreateWebhookSubscriptionConsoleCommand = new StravaCreateWebhookSubscriptionConsoleCommand(
            $this->getContainer()->get(Strava::class),
            $this->settingsWithWebhooks(enabled: true, verifyToken: 'el-token'),
            AppUrl::fromString('https://localhost/'),
            $this->logger = $this->createMock(LoggerInterface::class),
        );
    }

    private function settingsWithWebhooks(bool $enabled, string $verifyToken): SettingsRepository
    {
        $settingsRepository = $this->getContainer()->get(SettingsRepository::class);
        $settingsRepository->saveGroup(SettingsGroup::IMPORT, [
            'webhooks' => ['enabled' => $enabled, 'verifyToken' => $verifyToken],
        ]);

        return $settingsRepository;
    }

    protected function getConsoleCommand(): Command
    {
        return $this->stravaCreateWebhookSubscriptionConsoleCommand;
    }
}
