<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\ValueObject\String;

use App\Infrastructure\ValueObject\String\Path;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PathTest extends TestCase
{
    #[DataProvider('providePaths')]
    public function testItShouldParsePath(
        string $path,
        string $expectedFilename,
        string $expectedFilenameWithoutExtension,
        string $expectedExtension,
    ): void {
        self::assertEquals($expectedFilename, Path::fromString($path)->getFilename());
        self::assertEquals($expectedFilenameWithoutExtension, Path::fromString($path)->getFilenameWithoutExtension());
        self::assertEquals($expectedExtension, Path::fromString($path)->getExtension());
    }

    #[DataProvider('provideBasenames')]
    public function testItShouldReturnBasenamePreservingCase(string $path, string $expectedBasename): void
    {
        self::assertSame($expectedBasename, Path::fromString($path)->getBasename());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideBasenames(): iterable
    {
        yield 'uppercase extension preserved' => ['watch/Ride_2026-07-02.FIT', 'Ride_2026-07-02.FIT'];
        yield 'lowercase kept' => ['photo.jpg', 'photo.jpg'];
        yield 'no directory' => ['ride.FIT', 'ride.FIT'];
        yield 'mixed case name' => ['/var/data/MyRide.Gpx', 'MyRide.Gpx'];
    }

    #[DataProvider('provideImagePaths')]
    public function testItShouldTellWhetherThePathIsAServableImage(
        string $path,
        bool $expectedIsCanonical,
        bool $expectedIsSupportedImage,
    ): void {
        self::assertSame($expectedIsCanonical, Path::fromString($path)->isCanonical());
        self::assertSame($expectedIsSupportedImage, Path::fromString($path)->isSupportedImage());
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function provideImagePaths(): iterable
    {
        yield 'valid png' => ['activities/photo.png', true, true];
        yield 'uppercase extension' => ['activities/PHOTO.JPG', true, true];
        yield 'traversal' => ['../database/photo.png', false, true];
        yield 'empty segment' => ['activities//photo.png', false, true];
        yield 'current directory segment' => ['./activities/photo.png', false, true];
        yield 'leading slash' => ['/activities/photo.png', false, true];
        yield 'backslash' => ['.\\activities/photo.png', false, true];
        yield 'trailing slash' => ['activities/photo.png/', false, true];
        yield 'gif' => ['activities/photo.gif', true, false];
        yield 'svg' => ['activities/photo.svg', true, false];
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function providePaths(): iterable
    {
        yield 'simple' => ['photo.jpg', 'photo.jpg', 'photo', 'jpg'];
        yield 'uppercase extension is lowercased' => ['PHOTO.JPG', 'PHOTO.jpg', 'PHOTO', 'jpg'];
        yield 'double extension' => ['/var/data/archive.tar.gz', 'archive.tar.gz', 'archive.tar', 'gz'];
        yield 'with directory' => ['activities/ride.FIT', 'ride.fit', 'ride', 'fit'];
        yield 'no extension' => ['/var/data/noextension', 'noextension', 'noextension', ''];
    }
}
