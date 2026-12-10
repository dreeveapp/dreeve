<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api\V1\Gear;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Gear\GearId;
use App\Domain\Gear\GearRepository;
use App\Domain\Gear\Maintenance\GearComponent;
use App\Domain\Gear\Maintenance\GearComponentRepository;
use App\Domain\Gear\Maintenance\GearMaintenanceRepository;
use App\Domain\Gear\Maintenance\Log\GearMaintenanceLog;
use App\Domain\Gear\Maintenance\Log\GearMaintenanceLogRepository;
use App\Domain\Gear\Maintenance\Task\MaintenanceTaskId;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Security\Token\ApiToken;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\ControllerWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Gear\GearBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Component\HttpFoundation\Response;

class GearMaintenanceTaskSearchRequestHandlerTest extends ControllerWebTestCase
{
    use MatchesSnapshots;

    private ApiToken $token;

    public function testItListsMaintenanceTasksMostUrgentFirst(): void
    {
        static::getContainer()->get(GearMaintenanceRepository::class)->updateConfig(
            isFeatureEnabled: true,
            ignoreRetiredGear: true,
        );
        $gearComponentRepository = static::getContainer()->get(GearComponentRepository::class);
        foreach (Json::decode((string) file_get_contents(__DIR__.'/fixtures/gear-maintenance.json')) as $component) {
            $gearComponentRepository->add(GearComponent::fromArray($component));
        }

        $gearRepository = static::getContainer()->get(GearRepository::class);
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('bike-a'))->build());
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('bike-b'))->build());
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('retired-bike'))->withIsRetired(true)->build());

        $gearMaintenanceLogRepository = static::getContainer()->get(GearMaintenanceLogRepository::class);
        foreach (['chain-lube' => '2023-01-01', 'chain-replace' => '2023-01-01', 'pedals-service' => '2023-01-01', 'lights-charge' => '2023-10-07'] as $maintenanceTaskId => $performedOn) {
            $gearMaintenanceLogRepository->add(GearMaintenanceLog::create(
                gearId: GearId::fromUnprefixed('bike-a'),
                maintenanceTaskId: MaintenanceTaskId::fromUnprefixed($maintenanceTaskId),
                performedOn: SerializableDateTime::fromString($performedOn),
            ));
        }

        $activityRepository = static::getContainer()->get(ActivityRepository::class);
        $activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('1'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-06-01'))
                ->withGearId(GearId::fromUnprefixed('bike-a'))
                ->withDistance(Kilometer::from(620.44))
                ->build(),
            rawData: [],
        ));
        $activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('2'))
                ->withStartDateTime(SerializableDateTime::fromString('2023-06-02'))
                ->withGearId(GearId::fromUnprefixed('bike-b'))
                ->withDistance(Kilometer::from(370))
                ->build(),
            rawData: [],
        ));

        $this->client->request('GET', '/api/v1/gear/maintenance-tasks', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertResponseIsSuccessful();
        $this->assertMatchesJsonSnapshot((string) $this->client->getResponse()->getContent());
    }

    /**
     * @param list<string> $expectedMaintenanceTaskIds
     */
    #[DataProvider('provideGearFilters')]
    public function testItFiltersMaintenanceTasksByGear(string $gearId, array $expectedMaintenanceTaskIds): void
    {
        static::getContainer()->get(GearMaintenanceRepository::class)->updateConfig(
            isFeatureEnabled: true,
            ignoreRetiredGear: true,
        );
        $gearComponentRepository = static::getContainer()->get(GearComponentRepository::class);
        foreach (Json::decode((string) file_get_contents(__DIR__.'/fixtures/gear-maintenance.json')) as $component) {
            $gearComponentRepository->add(GearComponent::fromArray($component));
        }

        $gearRepository = static::getContainer()->get(GearRepository::class);
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('bike-a'))->build());
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('bike-b'))->build());
        $gearRepository->add(GearBuilder::fromDefaults()->withGearId(GearId::fromUnprefixed('retired-bike'))->withIsRetired(true)->build());

        $this->client->request('GET', '/api/v1/gear/maintenance-tasks?filters[gearId]='.$gearId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            $expectedMaintenanceTaskIds,
            array_column(Json::decode((string) $this->client->getResponse()->getContent())['maintenanceTasks'], 'id'),
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideGearFilters(): iterable
    {
        yield 'a bike with its own and shared components' => ['gear-bike-a', [
            'maintenanceTask-chain-lube',
            'maintenanceTask-chain-replace',
            'maintenanceTask-chain-clean',
            'maintenanceTask-pedals-service',
            'maintenanceTask-lights-charge',
        ]];
        yield 'a bike with only a shared component' => ['gear-bike-b', ['maintenanceTask-pedals-service']];
        yield 'retired gear that is ignored' => ['gear-retired-bike', []];
        yield 'unknown gear' => ['gear-unknown', []];
        yield 'an empty filter' => ['', [
            'maintenanceTask-chain-lube',
            'maintenanceTask-chain-replace',
            'maintenanceTask-chain-clean',
            'maintenanceTask-pedals-service',
            'maintenanceTask-summer-wheelset-hub-service',
            'maintenanceTask-lights-charge',
        ]];
    }

    public function testItRejectsAnUnprefixedGearId(): void
    {
        $this->client->request('GET', '/api/v1/gear/maintenance-tasks?filters[gearId]=bike-a', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame(
            'bad_request',
            Json::decode((string) $this->client->getResponse()->getContent())['error']
        );
    }

    public function testItListsNothingWhenTheFeatureIsNotEnabled(): void
    {
        $this->client->request('GET', '/api/v1/gear/maintenance-tasks', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            [
                'maintenanceTasks' => [],
                'pagination' => ['page' => 1, 'size' => 1, 'total' => 0, 'totalPages' => 0],
            ],
            Json::decode((string) $this->client->getResponse()->getContent()),
        );
    }

    #[\Override]
    protected function shouldSeedActivity(): bool
    {
        return false;
    }

    #[\Override]
    protected function prepareEnvironment(): void
    {
        $this->token = ApiToken::generate();
        $_SERVER['DREEVE_API_KEY'] = $_ENV['DREEVE_API_KEY'] = (string) $this->token;
    }
}
