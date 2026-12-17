<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity;

use App\Application\PageMetadata\OpenGraphImageCanvas;
use App\Application\PageMetadata\OpenGraphImageRenderer;
use App\Application\PageMetadata\OpenGraphImageTheme;
use App\Domain\Activity\ActivityOpenGraphImage;
use App\Domain\Settings\SettingsGroup;
use App\Domain\Settings\SettingsRepository;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityOpenGraphImageTest extends ContainerTestCase
{
    private const string PROFILE_PICTURE_URL = 'https://example.com/me.png';
    private const array WHITE = ['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0];

    private SettingsRepository $settingsRepository;

    public function testItRendersAPngOfTheOpenGraphSize(): void
    {
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );
        $size = getimagesizefromstring($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::LIGHT,
        ));

        $this->assertIsArray($size);
        $this->assertEquals([OpenGraphImageCanvas::WIDTH, OpenGraphImageCanvas::HEIGHT, 'image/png'], [$size[0], $size[1], $size['mime']]);
    }

    #[DataProvider('provideActivityNames')]
    public function testItRendersAnyActivityName(string $name): void
    {
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertInstanceOf(\GdImage::class, imagecreatefromstring(
            $openGraphImage->render(
                activity: ActivityBuilder::fromDefaults()->withName($name)->build(),
                theme: OpenGraphImageTheme::LIGHT,
            )
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideActivityNames(): iterable
    {
        yield 'a short name' => ['Zone 2'];
        yield 'a name that wraps' => ['Race: Community Racing Festival on Rolling Highlands'];
        yield 'a name that does not fit on two lines' => [str_repeat('Rolling Highlands ', 10)];
        yield 'a single word wider than the card' => [str_repeat('W', 60)];
        yield 'a name with emoji' => ['Morning Run 🏃‍♂️☀️'];
    }

    public function testItRendersTheDarkTheme(): void
    {
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertEquals(['red' => 32, 'green' => 40, 'blue' => 48, 'alpha' => 0], $this->pixelInsideTheAvatar($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::DARK,
        )));
    }

    public function testItDrawsTheProfilePicture(): void
    {
        $this->settingsRepository->saveGroup(SettingsGroup::GENERAL, [
            ...$this->settingsRepository->findGroup(SettingsGroup::GENERAL),
            'profilePictureUrl' => self::PROFILE_PICTURE_URL,
        ]);
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url, array $options): MockResponse => match ([$method, $url, $options['max_duration']]) {
                ['GET', self::PROFILE_PICTURE_URL, 3.0] => new MockResponse((string) file_get_contents(__DIR__.'/fixtures/profile-picture.png')),
                default => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
            },
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertEquals(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $this->pixelInsideTheAvatar($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::LIGHT,
        )));
    }

    public function testItSkipsAProfilePictureThatCannotBeFetched(): void
    {
        $this->settingsRepository->saveGroup(SettingsGroup::GENERAL, [
            ...$this->settingsRepository->findGroup(SettingsGroup::GENERAL),
            'profilePictureUrl' => self::PROFILE_PICTURE_URL,
        ]);
        $httpClient = new MockHttpClient(
            responseFactory: new MockResponse(info: ['error' => 'Timed out']),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertEquals(self::WHITE, $this->pixelInsideTheAvatar($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::LIGHT,
        )));
        $this->assertSame(1, $httpClient->getRequestsCount());
    }

    public function testItSkipsAProfilePictureThatIsNotAnImage(): void
    {
        $this->settingsRepository->saveGroup(SettingsGroup::GENERAL, [
            ...$this->settingsRepository->findGroup(SettingsGroup::GENERAL),
            'profilePictureUrl' => self::PROFILE_PICTURE_URL,
        ]);
        $httpClient = new MockHttpClient(
            responseFactory: new MockResponse('<html>Not found</html>'),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertEquals(self::WHITE, $this->pixelInsideTheAvatar($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::LIGHT,
        )));
        $this->assertSame(1, $httpClient->getRequestsCount());
    }

    public function testItDoesNotFetchAProfilePictureWhenNoneIsConfigured(): void
    {
        $httpClient = new MockHttpClient(
            responseFactory: fn (string $method, string $url): MockResponse => throw new \LogicException(sprintf('Unexpected request to "%s"', $url)),
        );

        $openGraphImage = new ActivityOpenGraphImage(
            settingsRepository: $this->settingsRepository,
            translator: $this->getContainer()->get(TranslatorInterface::class),
            httpClient: $httpClient,
            openGraphImageRenderer: $this->getContainer()->get(OpenGraphImageRenderer::class),
        );

        $this->assertEquals(self::WHITE, $this->pixelInsideTheAvatar($openGraphImage->render(
            activity: ActivityBuilder::fromDefaults()->build(),
            theme: OpenGraphImageTheme::LIGHT,
        )));
    }

    /**
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private function pixelInsideTheAvatar(string $png): array
    {
        $image = imagecreatefromstring($png);
        $this->assertInstanceOf(\GdImage::class, $image);

        $color = imagecolorat($image, 128, 90);
        $this->assertIsInt($color);

        return imagecolorsforindex($image, $color);
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->settingsRepository = $this->getContainer()->get(SettingsRepository::class);
    }
}
