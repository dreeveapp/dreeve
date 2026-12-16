<?php

declare(strict_types=1);

namespace App\Tests\Controller\File;

use App\Controller\File\LocalImageRequestHandler;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Config\DemoMode;
use App\Infrastructure\Security\Visitor;
use App\Tests\ContainerTestCase;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Security\Core\User\UserInterface;

class LocalImageRequestHandlerTest extends ContainerTestCase
{
    // 1x1 transparent PNG.
    private const string PNG_BYTES = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\x0bIDATx\xda\x63\xf8\xcf\xc0\xf0\x1f\x00\x05\x05\x02\x00\x4a\xd0\x9d\x6b\x00\x00\x00\x00IEND\xaeB`\x82";
    private FilesystemOperator $fileStorage;

    public function testItServesTheRealImageToALoggedInUserInDemoMode(): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: true, loggedIn: true);
        $response = $handler->handleActivityPhoto(filename: 'photo.png', request: new Request());

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertEquals('image/png', $response->headers->get('Content-Type'));
        $this->assertEquals(self::PNG_BYTES, $this->captureStreamedContent($response));
    }

    public function testItServesAnAnonymizedImageToAnAnonymousUserInDemoMode(): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: true, loggedIn: false);
        $response = $handler->handleActivityPhoto(filename: 'photo.png', request: new Request());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertEquals('/assets/images/anonymized/05.webp', $response->getTargetUrl());
        $this->assertFileExists(dirname(__DIR__, 3).'/public'.$response->getTargetUrl());
    }

    public function testItReturnsNotFoundWhenTheFileDoesNotExist(): void
    {
        $handler = $this->handler(demoModeIsEnabled: true, loggedIn: true);
        $response = $handler->handleActivityPhoto(filename: 'missing.png', request: new Request());

        $this->assertEquals(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testItServesTheRealImageToEveryoneWhenDemoModeIsDisabled(): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: false, loggedIn: false);
        $response = $handler->handleActivityPhoto(filename: 'photo.png', request: new Request());

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals(self::PNG_BYTES, $this->captureStreamedContent($response));
    }

    #[DataProvider('provideTrustedVisitors')]
    public function testItLetsTrustedVisitorsRevalidateActivityPhotos(bool $demoModeIsEnabled, bool $loggedIn): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(
            demoModeIsEnabled: $demoModeIsEnabled,
            loggedIn: $loggedIn,
        );
        $response = $handler->handleActivityPhoto(filename: 'photo.png', request: new Request());

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals('no-cache, private', $response->headers->get('Cache-Control'));
        $this->assertEquals('Cookie', $response->headers->get('Vary'));
        $this->assertNotEmpty($response->getEtag());
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideTrustedVisitors(): iterable
    {
        yield 'demo mode disabled' => [false, false];
        yield 'logged in user in demo mode' => [true, true];
    }

    public function testItAnswersNotModifiedToATrustedVisitorSendingAMatchingEtag(): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: false, loggedIn: false);
        $etag = (string) $handler->handleActivityPhoto(filename: 'photo.png', request: new Request())->getEtag();
        $response = $handler->handleActivityPhoto(
            filename: 'photo.png',
            request: Request::create('/', server: ['HTTP_IF_NONE_MATCH' => $etag]),
        );

        $this->assertNotInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals(Response::HTTP_NOT_MODIFIED, $response->getStatusCode());
        $this->assertEmpty($response->getContent());
        $this->assertNull($response->headers->get('Content-Type'));
        $this->assertEquals('Cookie', $response->headers->get('Vary'));
        $this->assertEquals($etag, $response->getEtag());

        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES.'changed', []);
        $response = $handler->handleActivityPhoto(
            filename: 'photo.png',
            request: Request::create('/', server: ['HTTP_IF_NONE_MATCH' => $etag]),
        );

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertNotEquals($etag, $response->getEtag());
    }

    public function testItRedirectsAnUntrustedVisitorEvenWithAValidEtag(): void
    {
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);

        $etag = (string) $this->handler(demoModeIsEnabled: false, loggedIn: false)
            ->handleActivityPhoto(filename: 'photo.png', request: new Request())
            ->getEtag();
        $response = $this->handler(demoModeIsEnabled: true, loggedIn: false)->handleActivityPhoto(
            filename: 'photo.png',
            request: Request::create('/', server: ['HTTP_IF_NONE_MATCH' => $etag]),
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertEquals(Response::HTTP_FOUND, $response->getStatusCode());
        $this->assertEquals('/assets/images/anonymized/05.webp', $response->getTargetUrl());
        $this->assertEquals('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertEquals('Cookie', $response->headers->get('Vary'));
        $this->assertNull($response->getEtag());
    }

    #[DataProvider('provideServableImages')]
    public function testItServesImagesWithALongLivedPrivateCacheHeader(string $path): void
    {
        $this->fileStorage->write($path, self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: false, loggedIn: false);
        $response = $handler->handle($path);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals('immutable, max-age=31536000, private', $response->headers->get('Cache-Control'));
        $this->assertEquals(self::PNG_BYTES, $this->captureStreamedContent($response));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideServableImages(): iterable
    {
        yield 'activity collection cover' => ['activity-collections/cover.png'];
        yield 'challenge logo' => ['challenges/logo.png'];
        yield 'gear' => ['gear/bike.png'];
        yield 'gear maintenance' => ['gear-maintenance/chain.png'];
    }

    #[DataProvider('provideUnservablePaths')]
    public function testItReturnsNotFoundForPathsItRefusesToServe(string $path): void
    {
        $this->fileStorage->write('logs/strava.log', 'secret', []);
        $this->fileStorage->write('strava-challenge-history.html', '<html></html>', []);
        $this->fileStorage->write('gear/logo.svg', '<svg></svg>', []);
        $this->fileStorage->write('activities/photo.png', self::PNG_BYTES, []);
        $this->fileStorage->write('Activities/photo.png', self::PNG_BYTES, []);
        $this->fileStorage->write('activitieſ/photo.png', self::PNG_BYTES, []);
        $this->fileStorage->write('logs/photo.png', self::PNG_BYTES, []);

        $handler = $this->handler(demoModeIsEnabled: false, loggedIn: false);

        $this->assertEquals(Response::HTTP_NOT_FOUND, $handler->handle($path)->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnservablePaths(): iterable
    {
        yield 'log file' => ['logs/strava.log'];
        yield 'html file' => ['strava-challenge-history.html'];
        yield 'no extension' => ['logs/strava'];
        yield 'path traversal' => ['../database/dreeve.db'];
        yield 'missing file' => ['gear/missing.png'];
        yield 'svg' => ['gear/logo.svg'];
        yield 'leading slash' => ['/activities/photo.png'];
        yield 'current directory segment' => ['./activities/photo.png'];
        yield 'backslash' => ['.\\activities/photo.png'];
        yield 'activity photo' => ['activities/photo.png'];
        yield 'activity photo in other casing' => ['Activities/photo.png'];
        yield 'activity photo in other unicode casing' => ['activitieſ/photo.png'];
        yield 'image outside the servable directories' => ['logs/photo.png'];
    }

    private function handler(bool $demoModeIsEnabled, bool $loggedIn): LocalImageRequestHandler
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($loggedIn ? $this->createStub(UserInterface::class) : null);

        return new LocalImageRequestHandler(
            fileStorage: $this->fileStorage,
            visitor: new Visitor(
                security: $security,
                demoMode: DemoMode::fromString($demoModeIsEnabled ? '1' : '0'),
                settingsRepository: $this->createStub(SettingsRepository::class),
            ),
        );
    }

    private function captureStreamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fileStorage = $this->getContainer()->get('file.storage');
    }
}
