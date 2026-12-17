<?php

declare(strict_types=1);

namespace App\Tests\Application\PageMetadata;

use App\Application\PageMetadata\OpenGraphCard;
use App\Application\PageMetadata\OpenGraphImageCanvas;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OpenGraphImageCanvasTest extends TestCase
{
    private const array WHITE = ['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0];

    public function testItDrawsAPngOfTheOpenGraphSize(): void
    {
        $png = new OpenGraphImageCanvas(KernelProjectDir::fromString(dirname(__DIR__, 3)))->draw(OpenGraphCard::fromArray([
            'theme' => 'light',
            'athleteName' => 'Robin',
            'profilePicture' => null,
            'subtitle' => 'Ride · January 1, 2023',
            'title' => 'Zone 2',
            'stats' => ['Distance' => '10 km', 'Moving time' => '1:00:00', 'Elevation' => '100 m'],
            'statsValueY' => 550,
            'statsValueSize' => 40,
        ]));

        $size = getimagesizefromstring($png);
        $this->assertIsArray($size);
        $this->assertEquals([OpenGraphImageCanvas::WIDTH, OpenGraphImageCanvas::HEIGHT, 'image/png'], [$size[0], $size[1], $size['mime']]);
        $this->assertEquals(self::WHITE, $this->pixelInsideTheAvatar($png));
    }

    #[DataProvider('provideTitles')]
    public function testItDrawsAnyTitle(string $title): void
    {
        $this->assertInstanceOf(\GdImage::class, imagecreatefromstring(
            new OpenGraphImageCanvas(KernelProjectDir::fromString(dirname(__DIR__, 3)))->draw(OpenGraphCard::fromArray([
                'theme' => 'light',
                'athleteName' => 'Robin',
                'profilePicture' => null,
                'subtitle' => 'Ride · January 1, 2023',
                'title' => $title,
                'stats' => ['Distance' => '10 km', 'Moving time' => '1:00:00', 'Elevation' => '100 m'],
                'statsValueY' => 550,
                'statsValueSize' => 40,
            ]))
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTitles(): iterable
    {
        yield 'a short title' => ['Zone 2'];
        yield 'a title that wraps' => ['Race: Community Racing Festival on Rolling Highlands'];
        yield 'a title that does not fit on two lines' => [str_repeat('Rolling Highlands ', 10)];
        yield 'a single word wider than the card' => [str_repeat('W', 60)];
        yield 'a title with emoji' => ['Morning Run 🏃‍♂️☀️'];
    }

    public function testItDrawsTheDarkTheme(): void
    {
        $this->assertEquals(['red' => 32, 'green' => 40, 'blue' => 48, 'alpha' => 0], $this->pixelInsideTheAvatar(
            new OpenGraphImageCanvas(KernelProjectDir::fromString(dirname(__DIR__, 3)))->draw(OpenGraphCard::fromArray([
                'theme' => 'dark',
                'athleteName' => 'Robin',
                'profilePicture' => null,
                'subtitle' => 'Ride · January 1, 2023',
                'title' => 'Zone 2',
                'stats' => ['Distance' => '10 km', 'Moving time' => '1:00:00', 'Elevation' => '100 m'],
                'statsValueY' => 550,
                'statsValueSize' => 40,
            ]))
        ));
    }

    public function testItDrawsTheProfilePicture(): void
    {
        $this->assertEquals(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $this->pixelInsideTheAvatar(
            new OpenGraphImageCanvas(KernelProjectDir::fromString(dirname(__DIR__, 3)))->draw(OpenGraphCard::fromArray([
                'theme' => 'light',
                'athleteName' => 'Robin',
                'profilePicture' => base64_encode((string) file_get_contents(__DIR__.'/fixtures/profile-picture.png')),
                'subtitle' => 'Ride · January 1, 2023',
                'title' => 'Zone 2',
                'stats' => ['Distance' => '10 km', 'Moving time' => '1:00:00', 'Elevation' => '100 m'],
                'statsValueY' => 550,
                'statsValueSize' => 40,
            ]))
        ));
    }

    public function testItSkipsAProfilePictureThatIsNotAnImage(): void
    {
        $this->assertEquals(self::WHITE, $this->pixelInsideTheAvatar(
            new OpenGraphImageCanvas(KernelProjectDir::fromString(dirname(__DIR__, 3)))->draw(OpenGraphCard::fromArray([
                'theme' => 'light',
                'athleteName' => 'Robin',
                'profilePicture' => base64_encode('<html>Not found</html>'),
                'subtitle' => 'Ride · January 1, 2023',
                'title' => 'Zone 2',
                'stats' => ['Distance' => '10 km', 'Moving time' => '1:00:00', 'Elevation' => '100 m'],
                'statsValueY' => 550,
                'statsValueSize' => 40,
            ]))
        ));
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
}
