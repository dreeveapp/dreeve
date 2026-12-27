<?php

declare(strict_types=1);

namespace App\Application\Import\SendImportSuccessfulNotification;

use App\Application\AppUrl;
use App\Domain\Activity\Activity;
use App\Domain\Integration\Notification\SendNotification\SendNotification;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class SendImportSuccessfulNotificationCommandHandler implements CommandHandler
{
    public function __construct(
        private CommandBus $commandBus,
        private SettingsRepository $settingsRepository,
        private AppUrl $appUrl,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof SendImportSuccessfulNotification);

        if (!$this->settingsRepository->notifications()->shouldNotifyOnSuccessfulImport()) {
            return;
        }

        $importedActivities = $command->getImportedActivities();
        $numberOfImportedActivities = count($importedActivities);
        $numberOfFailedFiles = $command->getNumberOfFailedFiles();

        $messages = [];
        $actionUrl = $this->appUrl;
        $actionLabel = 'Open app';

        if (1 === $numberOfImportedActivities) {
            /** @var Activity $activity */
            $activity = $importedActivities->getFirst();

            $messages[] = '1 new activity was imported';
            $actionUrl = $this->appUrl->withPath($this->urlGenerator->generate('activity', ['activityId' => (string) $activity->getId()]));
            $actionLabel = 'Open activity';
        } elseif ($numberOfImportedActivities > 1) {
            $messages[] = sprintf('%d new activities were imported', $numberOfImportedActivities);
            $actionUrl = $this->appUrl->withPath($this->urlGenerator->generate('activities'));
            $actionLabel = 'Open activities';
        }

        if (1 === $numberOfFailedFiles) {
            $messages[] = '1 file could not be imported';
        } elseif ($numberOfFailedFiles > 1) {
            $messages[] = sprintf('%d files could not be imported', $numberOfFailedFiles);
        }

        $this->commandBus->dispatch(new SendNotification(
            title: 'Import finished',
            message: [] === $messages ? 'No new activities were imported' : implode(', ', $messages),
            tags: [$numberOfFailedFiles > 0 ? 'warning' : '+1'],
            actionUrl: $actionUrl,
            actionLabel: $actionLabel,
        ));
    }
}
