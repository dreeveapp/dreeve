<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Domain\Activity\ActivityIdRepository;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Import\ImportMode;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\ProvideSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ControllerWebTestCase extends WebTestCase
{
    use ProvideSettings;

    protected KernelBrowser $client;

    private ?string $originalImportMode;
    /** @var array<string, string|null> */
    private array $originalKeys = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalImportMode = $_ENV['IMPORT_MODE'] ?? null;
        foreach (['DREEVE_API_KEY', 'DREEVE_MCP_KEY', 'DREEVE_MANAGED', 'OIDC_ISSUER_URL', 'OIDC_CLIENT_ID', 'OIDC_CLIENT_SECRET', 'OIDC_ALLOWED_USERS', 'OIDC_CA_FILE', 'AI_API_KEY'] as $envVar) {
            $this->originalKeys[$envVar] = $_ENV[$envVar] ?? null;
        }

        $this->prepareEnvironment();

        $this->client = static::createClient();
        $this->client->disableReboot();

        $this->provideSettings();

        if ($this->shouldSeedActivity()) {
            $this->seedActivity();
        }
    }

    protected function prepareEnvironment(): void
    {
    }

    protected function shouldSeedActivity(): bool
    {
        return true;
    }

    protected function seedActivity(): void
    {
        /** @var ActivityIdRepository $activityIdRepository */
        $activityIdRepository = $this->getContainer()->get(ActivityIdRepository::class);
        if ($activityIdRepository->count() > 0) {
            return;
        }

        /** @var ActivityRepository $activityRepository */
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $activityRepository->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()->build(),
            [],
        ));
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (null === $this->originalImportMode) {
            unset($_SERVER['IMPORT_MODE'], $_ENV['IMPORT_MODE']);
        } else {
            $_SERVER['IMPORT_MODE'] = $_ENV['IMPORT_MODE'] = $this->originalImportMode;
        }

        // Superglobals outlive the kernel, and the suite runs order-randomized, so a test that
        // configures an API key would otherwise leak it into one asserting there is none.
        foreach ($this->originalKeys as $envVar => $originalKey) {
            if (null === $originalKey) {
                unset($_SERVER[$envVar], $_ENV[$envVar]);
            } else {
                $_SERVER[$envVar] = $_ENV[$envVar] = $originalKey;
            }
        }

        parent::tearDown();
    }

    protected function withImportMode(ImportMode $importMode): void
    {
        $_SERVER['IMPORT_MODE'] = $_ENV['IMPORT_MODE'] = $importMode->value;

        $this->rebootClient();
    }

    protected function withManagedMode(): void
    {
        $_SERVER['DREEVE_MANAGED'] = $_ENV['DREEVE_MANAGED'] = '1';

        $this->rebootClient();
    }

    protected function withApiKey(string $apiKey): void
    {
        $_SERVER['DREEVE_API_KEY'] = $_ENV['DREEVE_API_KEY'] = $apiKey;

        $this->rebootClient();
    }

    protected function withMcpKey(string $mcpKey): void
    {
        $_SERVER['DREEVE_MCP_KEY'] = $_ENV['DREEVE_MCP_KEY'] = $mcpKey;

        $this->rebootClient();
    }

    protected function withOidc(string $issuerUrl, string $clientId, string $clientSecret, string $allowedUsers, string $caFile): void
    {
        $_SERVER['OIDC_ISSUER_URL'] = $_ENV['OIDC_ISSUER_URL'] = $issuerUrl;
        $_SERVER['OIDC_CLIENT_ID'] = $_ENV['OIDC_CLIENT_ID'] = $clientId;
        $_SERVER['OIDC_CLIENT_SECRET'] = $_ENV['OIDC_CLIENT_SECRET'] = $clientSecret;
        $_SERVER['OIDC_ALLOWED_USERS'] = $_ENV['OIDC_ALLOWED_USERS'] = $allowedUsers;
        $_SERVER['OIDC_CA_FILE'] = $_ENV['OIDC_CA_FILE'] = $caFile;

        $this->rebootClient();
    }

    private function rebootClient(): void
    {
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->disableReboot();

        // Booting a new kernel wiped the in memory build storage, mark the app as built again.
        if ($this->shouldSeedActivity()) {
            $this->seedActivity();
        }
    }
}
