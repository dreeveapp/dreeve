<?php

declare(strict_types=1);

namespace App\Tests\Domain\Import\FileParser\Fit;

use App\Domain\Import\FileParser\Fit\FitManufacturer;
use App\Domain\Import\FileParser\Fit\FitProduct;
use App\Infrastructure\Serialization\Json;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

class FitProductTest extends TestCase
{
    use MatchesSnapshots;

    public function testItResolvesEveryKnownProduct(): void
    {
        $reflection = new \ReflectionClass(FitProduct::class);
        /** @var array<int, string> $garmin */
        $garmin = $reflection->getConstant('GARMIN');
        /** @var array<int, string> $favero */
        $favero = $reflection->getConstant('FAVERO');

        $names = ['garmin' => [], 'favero' => []];
        foreach (array_keys($garmin) as $productId) {
            $names['garmin'][$productId] = FitProduct::create(
                manufacturer: FitManufacturer::fromId(FitManufacturer::GARMIN),
                productId: $productId,
            )->getName();
        }
        foreach (array_keys($favero) as $productId) {
            $names['favero'][$productId] = FitProduct::create(
                manufacturer: FitManufacturer::fromId(FitManufacturer::FAVERO_ELECTRONICS),
                productId: $productId,
            )->getName();
        }

        $this->assertMatchesJsonSnapshot(Json::encode($names));
    }

    public function testItResolvesAProductForEverySupportedManufacturer(): void
    {
        $this->assertSame('Garmin HRM-Run', FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::GARMIN),
            productId: 8,
        )->getName());
        $this->assertSame('Dynastream OEM HRM-Run', FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::DYNASTREAM_OEM),
            productId: 8,
        )->getName());
        $this->assertSame('Dynastream HRM-Run', FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::DYNASTREAM),
            productId: 8,
        )->getName());
        $this->assertSame('Tacx HRM-Run', FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::TACX),
            productId: 8,
        )->getName());
        $this->assertSame('Favero Electronics Assioma Duo', FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::FAVERO_ELECTRONICS),
            productId: 12,
        )->getName());
    }

    public function testItReturnsNullForUnsupportedManufacturer(): void
    {
        // Suunto (23) has no product enum, even for a product id we would otherwise know.
        $this->assertNull(FitProduct::create(
            manufacturer: FitManufacturer::fromId(23),
            productId: 3121,
        )->getName());
    }

    public function testItReturnsNullForUnknownProductId(): void
    {
        $this->assertNull(FitProduct::create(
            manufacturer: FitManufacturer::fromId(FitManufacturer::GARMIN),
            productId: 99999999,
        )->getName());
    }
}
