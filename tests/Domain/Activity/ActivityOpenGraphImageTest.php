<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity;

use App\Application\PageMetadata\OpenGraphImageRenderer;
use App\Domain\Activity\ActivityOpenGraphImage;
use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Process\ProcessFactory;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Theme\ImageTheme;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use App\Tests\ContainerTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityOpenGraphImageTest extends ContainerTestCase
{
    private const string PROFILE_PICTURE_URL = 'https://example.com/me.png';

    private SettingsRepository $settingsRepository;

    public function testItRendersTheActivityCard(): void
    {
        $kernelProjectDir = $this->getContainer()->get(KernelProjectDir::class);
        $processFactory = $this->createMock(ProcessFactory::class);
        $processFactory
            ->expects($this->once())
            ->method('create')
            ->with(['php', $kernelProjectDir.'/bin/render-og-image'])
            ->willReturn(new Process(['cat']));
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: new OpenGraphImageRenderer(
                processFactory: $processFactory,
                kernelProjectDir: $kernelProjectDir,
            ),
        );

        $this->assertEquals([
            'theme' => 'dark',
            'athleteName' => 'Robin Ingelbrecht',
            'profilePicture' => null,
            'subtitle' => 'Ride · October 10, 2023',
            'title' => 'Test activity',
            'stats' => ['Distance' => '10.00 km', 'Moving time' => '10s', 'Elevation' => '0 m'],
            'statsValueY' => 550,
            'statsValueSize' => 40,
        ], Json::decode($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: ImageTheme::DARK,
        )));
    }

    public function testItFetchesTheProfilePicture(): void
    {
        $this->settingsRepository->saveGroup(SettingsGroup::GENERAL, [
            ...$this->settingsRepository->findGroup(SettingsGroup::GENERAL),
            'profilePictureUrl' => self::PROFILE_PICTURE_URL,
        ]);
        $kernelProjectDir = $this->getContainer()->get(KernelProjectDir::class);
        $processFactory = $this->createMock(ProcessFactory::class);
        $processFactory
            ->expects($this->once())
            ->method('create')
            ->with(['php', $kernelProjectDir.'/bin/render-og-image'])
            ->willReturn(new Process(['cat']));
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url, array $options): MockResponse => match ([$method, $url, $options['max_duration']]) {
                ['GET', self::PROFILE_PICTURE_URL, 3.0] => new MockResponse('profile-picture'),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: new OpenGraphImageRenderer(
                processFactory: $processFactory,
                kernelProjectDir: $kernelProjectDir,
            ),
        );

        $this->assertSame(base64_encode('profile-picture'), Json::decode($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: ImageTheme::LIGHT,
        ))['profilePicture']);
    }

    public function testItSkipsAProfilePictureThatCannotBeFetched(): void
    {
        $this->settingsRepository->saveGroup(SettingsGroup::GENERAL, [
            ...$this->settingsRepository->findGroup(SettingsGroup::GENERAL),
            'profilePictureUrl' => self::PROFILE_PICTURE_URL,
        ]);
        $kernelProjectDir = $this->getContainer()->get(KernelProjectDir::class);
        $processFactory = $this->createMock(ProcessFactory::class);
        $processFactory
            ->expects($this->once())
            ->method('create')
            ->with(['php', $kernelProjectDir.'/bin/render-og-image'])
            ->willReturn(new Process(['cat']));
        $httpClient = new MockHttpClient(
            responseFactory: new MockResponse(info: ['error' => 'Timed out']),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: new OpenGraphImageRenderer(
                processFactory: $processFactory,
                kernelProjectDir: $kernelProjectDir,
            ),
        );

        $this->assertNull(Json::decode($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: ImageTheme::LIGHT,
        ))['profilePicture']);
        $this->assertSame(1, $httpClient->getRequestsCount());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->settingsRepository = $this->getContainer()->get(SettingsRepository::class);
    }
}
