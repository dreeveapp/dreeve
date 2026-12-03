<?php

declare(strict_types=1);

namespace App\Tests\Domain\Settings\UpdateSettings;

use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\UpdateSettings\UpdateSettings;
use App\Infrastructure\Cache\Cacheability;
use App\Infrastructure\Cache\CacheableRenderer;
use App\Infrastructure\Cache\Render\RenderCache;
use App\Infrastructure\Cache\Tag\CacheTags;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Tests\ContainerTestCase;
use App\Tests\Infrastructure\Cache\RenderStub;

class UpdateSettingsCommandHandlerTest extends ContainerTestCase
{
    private CommandBus $commandBus;
    private SettingsRepository $settingsRepository;
    private CacheableRenderer $cacheableRenderer;

    public function testItUpdatesGeneralSettings(): void
    {
        $data = [
            'profilePictureUrl' => null,
            'birthday' => '1990-01-01',
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'maxHeartRateFormula' => 'fox',
            'restingHeartRateFormula' => 'heuristicAgeBased',
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::GENERAL->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::GENERAL));
    }

    public function testItUpdatesAppearanceSettings(): void
    {
        $data = [
            'appSubTitle' => 'A brand new subtitle',
            'unitSystem' => 'imperial',
            'locale' => 'nl_BE',
            'timeFormat' => 12,
            'dateFormat' => [
                'short' => 'm-d-y',
                'normal' => 'm-d-Y',
            ],
            'photos' => [
                'hidePhotosForSportTypes' => ['VirtualRide'],
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::APPEARANCE->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::APPEARANCE));
    }

    public function testItUpdatesImportSettings(): void
    {
        $data = [
            'numberOfNewActivitiesToProcessPerImport' => 100,
            'sportTypesToImport' => ['Ride'],
            'activityVisibilitiesToImport' => ['everyone'],
            'skipActivitiesRecordedBefore' => '2023-09-01',
            'activitiesToSkipDuringImport' => ['123'],
            'optInToSegmentDetailImport' => false,
            'skipImageDownloadDuringImport' => true,
            'webhooks' => [
                'enabled' => true,
                'verifyToken' => 'el-token',
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::IMPORT->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::IMPORT));
    }

    public function testItUpdatesMetricsSettings(): void
    {
        $data = [
            'eddington' => [
                [
                    'label' => 'Ride',
                    'showInDashboardWidget' => false,
                    'sportTypesToInclude' => ['Ride', 'VirtualRide'],
                ],
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::METRICS->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::METRICS));
    }

    public function testItUpdatesAISettings(): void
    {
        $data = [
            'ai' => [
                'enabled' => true,
                'provider' => 'openAI',
                'configuration' => [
                    'key' => 'my-key',
                    'model' => 'cool-model',
                ],
                'agent' => [
                    'commands' => [
                        ['command' => 'ftp', 'message' => 'What is my FTP?'],
                    ],
                ],
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::AI->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::AI));
    }

    public function testItUpdatesNotificationSettings(): void
    {
        $data = [
            'notifications' => [
                'services' => ['discord://token@webhookid?thread_id=123456789'],
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::NOTIFICATIONS->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::NOTIFICATIONS));
    }

    public function testItOnlyInvalidatesRendersOfTheGroupThatWasSaved(): void
    {
        $cacheability = Cacheability::for('stub', CacheTags::empty());
        $render = new RenderStub();
        $this->cacheableRenderer->render($cacheability, $render(...));

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::ZWIFT->value,
            'data' => ['level' => 100, 'racingScore' => 511],
        ])));

        $this->cacheableRenderer->render($cacheability, $render(...));
        $this->assertEquals(1, $render->renderCount);

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::APPEARANCE->value,
            'data' => ['unitSystem' => 'imperial', 'locale' => 'nl_BE'],
        ])));

        $this->cacheableRenderer->render($cacheability, $render(...));
        $this->assertEquals(2, $render->renderCount);
    }

    public function testItRejectsInvalidAISettings(): void
    {
        $this->expectExceptionObject(new CouldNotDeserializeCommand('commands must not start with a slash. (/ftp)'));

        UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::AI->value,
            'data' => [
                'ai' => [
                    'agent' => [
                        'commands' => [
                            ['command' => '/ftp', 'message' => 'What is my FTP?'],
                        ],
                    ],
                ],
            ],
        ]));
    }

    public function testItUpdatesZwiftSettings(): void
    {
        $data = [
            'level' => 100,
            'racingScore' => 511,
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::ZWIFT->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::ZWIFT));
    }

    public function testItUpdatesDaemonSettings(): void
    {
        $data = [
            'cron' => [
                'runStravaImportAndBuildApp' => ['expression' => '0 3 * * *', 'enabled' => true],
                'gearMaintenanceNotification' => ['expression' => '0 4 * * *', 'enabled' => false],
                'appUpdateAvailableNotification' => ['expression' => '0 5 * * *', 'enabled' => false],
            ],
        ];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::DAEMON->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::DAEMON));
    }

    public function testItUpdatesSecuritySettings(): void
    {
        $data = ['requiresAuthentication' => false];

        $this->commandBus->dispatch(UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::SECURITY->value,
            'data' => $data,
        ])));

        $this->assertEquals($data, $this->settingsRepository->findGroup(SettingsGroup::SECURITY));
    }

    public function testItRejectsUnknownSettings(): void
    {
        $this->expectExceptionObject(new CouldNotDeserializeCommand('Unknown setting "level" for group "appearance"'));

        UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::APPEARANCE->value,
            'data' => ['unitSystem' => 'metric', 'level' => 80],
        ]));
    }

    public function testItRejectsInvalidDaemonSettings(): void
    {
        $this->expectExceptionObject(new CouldNotDeserializeCommand('"not-a-cron" is not a valid cron expression'));

        UpdateSettings::fromPayload(Input::from([
            'group' => SettingsGroup::DAEMON->value,
            'data' => [
                'cron' => [
                    'runStravaImportAndBuildApp' => ['expression' => 'not-a-cron', 'enabled' => true],
                ],
            ],
        ]));
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->commandBus = $this->getContainer()->get(CommandBus::class);
        $this->settingsRepository = $this->getContainer()->get(SettingsRepository::class);
        $this->cacheableRenderer = $this->getContainer()->get(CacheableRenderer::class);
        $this->getContainer()->get(RenderCache::class)->clear();
    }
}
