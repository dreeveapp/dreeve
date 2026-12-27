<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\SendImportSuccessfulNotification;

use App\Application\AppUrl;
use App\Application\Import\ImportedActivities;
use App\Application\Import\SendImportSuccessfulNotification\SendImportSuccessfulNotification;
use App\Application\Import\SendImportSuccessfulNotification\SendImportSuccessfulNotificationCommandHandler;
use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityId;
use App\Domain\Integration\Notification\SendNotification\SendNotification;
use App\Domain\Settings\DbalSettingsRepository;
use App\Domain\Settings\SettingsGroup;
use App\Infrastructure\ValueObject\String\Url;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Infrastructure\CQRS\Command\Bus\SpyCommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SendImportSuccessfulNotificationCommandHandlerTest extends ContainerTestCase
{
    public function testHandleWithoutImportedActivities(): void
    {
        $commandBus = new SpyCommandBus();
        $handler = new SendImportSuccessfulNotificationCommandHandler(
            commandBus: $commandBus,
            settingsRepository: $this->getContainer()->get(DbalSettingsRepository::class),
            appUrl: AppUrl::fromString('https://dreeve.test/'),
            urlGenerator: $this->getContainer()->get(UrlGeneratorInterface::class),
        );

        $handler->handle(new SendImportSuccessfulNotification(
            importedActivities: ImportedActivities::empty(),
            numberOfFailedFiles: 0,
        ));

        $this->assertEquals(
            [
                new SendNotification(
                    title: 'Import finished',
                    message: 'No new activities were imported',
                    tags: ['+1'],
                    actionUrl: AppUrl::fromString('https://dreeve.test/'),
                ),
            ],
            $commandBus->getDispatchedCommands(),
        );
    }

    public function testHandleWithOneImportedActivity(): void
    {
        $commandBus = new SpyCommandBus();
        $handler = new SendImportSuccessfulNotificationCommandHandler(
            commandBus: $commandBus,
            settingsRepository: $this->getContainer()->get(DbalSettingsRepository::class),
            appUrl: AppUrl::fromString('https://dreeve.test/base/'),
            urlGenerator: $this->getContainer()->get(UrlGeneratorInterface::class),
        );

        $handler->handle(new SendImportSuccessfulNotification(
            importedActivities: ImportedActivities::fromArray([
                ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed('1'))
                    ->build(),
            ]),
            numberOfFailedFiles: 0,
        ));

        $this->assertEquals(
            [
                new SendNotification(
                    title: 'Import finished',
                    message: '1 new activity was imported',
                    tags: ['+1'],
                    actionUrl: Url::fromString('https://dreeve.test/base/activities/activity-1'),
                    actionLabel: 'Open activity',
                ),
            ],
            $commandBus->getDispatchedCommands(),
        );
    }

    public function testHandleWithMultipleImportedActivities(): void
    {
        $commandBus = new SpyCommandBus();
        $handler = new SendImportSuccessfulNotificationCommandHandler(
            commandBus: $commandBus,
            settingsRepository: $this->getContainer()->get(DbalSettingsRepository::class),
            appUrl: AppUrl::fromString('https://dreeve.test'),
            urlGenerator: $this->getContainer()->get(UrlGeneratorInterface::class),
        );

        $handler->handle(new SendImportSuccessfulNotification(
            importedActivities: ImportedActivities::fromArray(array_map(
                static fn (int $number): Activity => ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed((string) $number))
                    ->build(),
                range(1, 3),
            )),
            numberOfFailedFiles: 0,
        ));

        $this->assertEquals(
            [
                new SendNotification(
                    title: 'Import finished',
                    message: '3 new activities were imported',
                    tags: ['+1'],
                    actionUrl: Url::fromString('https://dreeve.test/activities'),
                    actionLabel: 'Open activities',
                ),
            ],
            $commandBus->getDispatchedCommands(),
        );
    }

    #[DataProvider('provideRunsWithFailedFiles')]
    public function testHandleWithFailedFiles(
        int $numberOfImportedActivities,
        int $numberOfFailedFiles,
        SendNotification $expectedNotification,
    ): void {
        $commandBus = new SpyCommandBus();
        $handler = new SendImportSuccessfulNotificationCommandHandler(
            commandBus: $commandBus,
            settingsRepository: $this->getContainer()->get(DbalSettingsRepository::class),
            appUrl: AppUrl::fromString('https://dreeve.test'),
            urlGenerator: $this->getContainer()->get(UrlGeneratorInterface::class),
        );

        $importedActivities = ImportedActivities::empty();
        for ($number = 1; $number <= $numberOfImportedActivities; ++$number) {
            $importedActivities->add(ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed((string) $number))
                ->build());
        }

        $handler->handle(new SendImportSuccessfulNotification(
            importedActivities: $importedActivities,
            numberOfFailedFiles: $numberOfFailedFiles,
        ));

        $this->assertEquals(
            [$expectedNotification],
            $commandBus->getDispatchedCommands(),
        );
    }

    /**
     * @return iterable<string, array{int, int, SendNotification}>
     */
    public static function provideRunsWithFailedFiles(): iterable
    {
        yield 'nothing imported, one failed file' => [0, 1, new SendNotification(
            title: 'Import finished',
            message: '1 file could not be imported',
            tags: ['warning'],
            actionUrl: AppUrl::fromString('https://dreeve.test'),
        )];
        yield 'one imported, two failed files' => [1, 2, new SendNotification(
            title: 'Import finished',
            message: '1 new activity was imported, 2 files could not be imported',
            tags: ['warning'],
            actionUrl: Url::fromString('https://dreeve.test/activities/activity-1'),
            actionLabel: 'Open activity',
        )];
        yield 'multiple imported, one failed file' => [3, 1, new SendNotification(
            title: 'Import finished',
            message: '3 new activities were imported, 1 file could not be imported',
            tags: ['warning'],
            actionUrl: Url::fromString('https://dreeve.test/activities'),
            actionLabel: 'Open activities',
        )];
    }

    public function testHandleWhenTheSuccessfulImportNotificationIsDisabled(): void
    {
        $settingsRepository = $this->getContainer()->get(DbalSettingsRepository::class);
        $settingsRepository->saveGroup(SettingsGroup::NOTIFICATIONS, [
            'notifications' => ['notifyOnSuccessfulBuild' => false],
        ]);

        $commandBus = new SpyCommandBus();
        $handler = new SendImportSuccessfulNotificationCommandHandler(
            commandBus: $commandBus,
            settingsRepository: $settingsRepository,
            appUrl: AppUrl::fromString('https://dreeve.test'),
            urlGenerator: $this->getContainer()->get(UrlGeneratorInterface::class),
        );

        $handler->handle(new SendImportSuccessfulNotification(
            importedActivities: ImportedActivities::empty(),
            numberOfFailedFiles: 0,
        ));

        $this->assertEmpty($commandBus->getDispatchedCommands());
    }
}
