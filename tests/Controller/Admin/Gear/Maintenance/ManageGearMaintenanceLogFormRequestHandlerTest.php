<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Gear\Maintenance;

use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Gear\GearId;
use App\Domain\Gear\GearRepository;
use App\Domain\Gear\Maintenance\GearComponentId;
use App\Domain\Gear\Maintenance\GearComponentRepository;
use App\Domain\Gear\Maintenance\Installation\GearComponentInstallation;
use App\Domain\Gear\Maintenance\Installation\InstallationParent;
use App\Domain\Gear\Maintenance\Log\GearMaintenanceLog;
use App\Domain\Gear\Maintenance\Log\GearMaintenanceLogRepository;
use App\Domain\Gear\Maintenance\Task\IntervalUnit;
use App\Domain\Gear\Maintenance\Task\MaintenanceTask;
use App\Domain\Gear\Maintenance\Task\MaintenanceTaskId;
use App\Infrastructure\Exception\EntityNotFound;
use App\Infrastructure\ValueObject\String\Name;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Gear\GearBuilder;
use App\Tests\Domain\Gear\Maintenance\GearComponentBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

class ManageGearMaintenanceLogFormRequestHandlerTest extends AdminWebTestCase
{
    public function testRendersTheDeleteConfirmation(): void
    {
        static::getContainer()->get(GearComponentRepository::class)->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('g10130856'))
                ->withName('Race bike')
                ->build()
        );

        $log = GearMaintenanceLog::create(
            gearId: GearId::fromUnprefixed('g10130856'),
            maintenanceTaskId: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
            performedOn: SerializableDateTime::fromString('2025-01-01 00:00:00'),
        );
        static::getContainer()->get(GearMaintenanceLogRepository::class)->add($log);

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/gear/maintenance-logs/'.$log->getId().'/delete');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Delete maintenance log', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="delete-gear-maintenance-log"]');
        $this->assertCount(1, $form);
        $this->assertSame((string) $log->getId(), $form->filter('input[name="gearMaintenanceLogId"]')->attr('value'));
        $this->assertCount(1, $form->filter('button.btn--danger'));

        $formText = $form->text();
        $this->assertStringContainsString('Race bike', $formText);
        $this->assertStringContainsString('Some cool chain', $formText);
        $this->assertStringContainsString('Lube', $formText);
    }

    #[TestWith(['delete'])]
    #[TestWith(['edit'])]
    public function testCannotManageALogWhoseGearWasDeleted(string $action): void
    {
        static::getContainer()->get(GearComponentRepository::class)->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        $log = GearMaintenanceLog::create(
            gearId: GearId::fromUnprefixed('g999'),
            maintenanceTaskId: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
            performedOn: SerializableDateTime::fromString('2025-01-01 00:00:00'),
        );
        static::getContainer()->get(GearMaintenanceLogRepository::class)->add($log);

        $this->client->loginUser($this->adminUser());
        $this->client->catchExceptions(false);

        $this->expectExceptionObject(new EntityNotFound(sprintf('Gear maintenance log "%s" is no longer available', $log->getId())));
        $this->client->request('GET', '/admin/gear/maintenance-logs/'.$log->getId().'/'.$action);
    }

    public function testRendersTheRegisterForm(): void
    {
        static::getContainer()->get(GearComponentRepository::class)->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withInstallation(GearComponentInstallation::create(
                parent: InstallationParent::gear(GearId::fromUnprefixed('g10130856')),
                from: null,
                until: null,
                sportTypes: SportTypes::empty(),
            ))
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('g10130856'))
                ->withName('Race bike')
                ->build()
        );

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/gear/maintenance-logs/register');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Register maintenance', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="add-gear-maintenance-log"]');
        $this->assertCount(1, $form);

        $this->assertCount(1, $form->filter('select[name="maintenanceTaskId"]'));
        $this->assertCount(1, $form->filter('select[name="gearId"]'));
        $this->assertCount(1, $form->filter('input[name="performedOn"][type="date"]'));

        $this->assertGreaterThan(1, $form->filter('select#gml-component option')->count());
        $this->assertSame('gml-component', $form->filter('select[name="maintenanceTaskId"]')->attr('data-depends-on'));
        $this->assertSame('gml-component', $form->filter('select[name="gearId"]')->attr('data-depends-on'));

        $this->assertGreaterThan(0, $form->filter('select[name="maintenanceTaskId"] option[data-when]')->count());
        $this->assertStringContainsString('Lube', $form->filter('select[name="maintenanceTaskId"]')->text());
        $this->assertStringContainsString('Race bike', $form->filter('select[name="gearId"]')->text());
    }

    public function testTheRegisterFormDoesNotOfferRetiredComponents(): void
    {
        $gearComponentRepository = static::getContainer()->get(GearComponentRepository::class);
        $gearComponentRepository->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withIsRetired(true)
            ->withInstallation(GearComponentInstallation::create(
                parent: InstallationParent::gear(GearId::fromUnprefixed('g10130856')),
                from: null,
                until: null,
                sportTypes: SportTypes::empty(),
            ))
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        $gearComponentRepository->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('di-2'))
            ->withLabel('DI2 Battery')
            ->withInstallation(GearComponentInstallation::create(
                parent: InstallationParent::gear(GearId::fromUnprefixed('g10130856')),
                from: null,
                until: null,
                sportTypes: SportTypes::empty(),
            ))
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('di-2-charged'),
                label: Name::fromString('Charge'),
                intervalValue: 11,
                intervalUnit: IntervalUnit::EVERY_X_HOURS_USED,
            ))
            ->build());
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('g10130856'))
                ->withName('Race bike')
                ->build()
        );

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/gear/maintenance-logs/register');

        $this->assertResponseIsSuccessful();
        $componentOptions = $crawler->filter('select#gml-component')->text();
        $this->assertStringNotContainsString('Some cool chain', $componentOptions);
        $this->assertStringContainsString('DI2 Battery', $componentOptions);
    }

    public function testRendersTheEditFormPrefilledWithTheLog(): void
    {
        static::getContainer()->get(GearComponentRepository::class)->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('g10130856'))
                ->withName('Race bike')
                ->build()
        );

        $log = GearMaintenanceLog::create(
            gearId: GearId::fromUnprefixed('g10130856'),
            maintenanceTaskId: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
            performedOn: SerializableDateTime::fromString('2025-01-01 00:00:00'),
        );
        static::getContainer()->get(GearMaintenanceLogRepository::class)->add($log);

        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/gear/maintenance-logs/'.$log->getId().'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Edit maintenance log', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="update-gear-maintenance-log"]');
        $this->assertCount(1, $form);

        $this->assertSame((string) $log->getId(), $form->filter('input[name="gearMaintenanceLogId"]')->attr('value'));
        $this->assertSame('2025-01-01', $form->filter('input[name="performedOn"]')->attr('value'));

        $this->assertCount(0, $form->filter('select[name="gearId"]'));
        $this->assertCount(0, $form->filter('select[name="maintenanceTaskId"]'));
        $formText = $form->text();
        $this->assertStringContainsString('Race bike', $formText);
        $this->assertStringContainsString('Some cool chain', $formText);
        $this->assertStringContainsString('Lube', $formText);
    }

    public function testCannotEditALogWhoseMaintenanceTaskWasDeleted(): void
    {
        static::getContainer()->get(GearComponentRepository::class)->add(GearComponentBuilder::fromDefaults()
            ->withGearComponentId(GearComponentId::fromUnprefixed('chain'))
            ->withLabel('Some cool chain')
            ->withMaintenanceTask(MaintenanceTask::create(
                id: MaintenanceTaskId::fromUnprefixed('chain-lubed'),
                label: Name::fromString('Lube'),
                intervalValue: 500,
                intervalUnit: IntervalUnit::EVERY_X_KILOMETERS_USED,
            ))
            ->build());
        static::getContainer()->get(GearRepository::class)->add(
            GearBuilder::fromDefaults()
                ->withGearId(GearId::fromUnprefixed('g10130856'))
                ->withName('Race bike')
                ->build()
        );
        $log = GearMaintenanceLog::create(
            gearId: GearId::fromUnprefixed('g10130856'),
            maintenanceTaskId: MaintenanceTaskId::fromUnprefixed('chain-removed'),
            performedOn: SerializableDateTime::fromString('2025-01-01 00:00:00'),
        );
        static::getContainer()->get(GearMaintenanceLogRepository::class)->add($log);

        $this->client->loginUser($this->adminUser());
        $this->client->catchExceptions(false);

        $this->expectExceptionObject(new EntityNotFound(sprintf('Gear maintenance log "%s" is no longer available', $log->getId())));
        $this->client->request('GET', '/admin/gear/maintenance-logs/'.$log->getId().'/edit');
    }

    #[DataProvider('provideRedirectToQueryParams')]
    public function testItHonoursASafeRedirectToOnEveryExit(string $redirectTo, string $expected): void
    {
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request(
            'GET',
            '/admin/gear/maintenance-logs/register?redirectTo='.urlencode($redirectTo)
        );

        $this->assertResponseIsSuccessful();

        $this->assertSame($expected, $crawler->filter('form[data-dispatch-command]')->attr('data-redirect'));
        $this->assertSame($expected, $crawler->filter('a[aria-label="Close"]')->attr('href'));
        $this->assertSame($expected, $crawler->filter('a.btn--secondary')->attr('href'));
    }

    public static function provideRedirectToQueryParams(): \Generator
    {
        yield 'a path within the app' => ['/gear/maintenance', '/gear/maintenance'];
        yield 'absolute url' => ['https://evil.com', '/admin/gear/maintenance-logs'];
    }
}
