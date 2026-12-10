<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gear;

use App\Domain\Activity\ActivityTypes;
use App\Domain\Gear\Gear;
use App\Domain\Gear\GearType;
use App\Domain\Import\ImportMode;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Time\Seconds;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GearTest extends TestCase
{
    #[DataProvider('provideMovingTimeFormatted')]
    public function testGetMovingTimeFormatted(?Meter $distanceInMeter, ?Seconds $movingTime, string $expectedResult): void
    {
        $builder = GearBuilder::fromDefaults();
        if ($distanceInMeter instanceof Meter) {
            $builder = $builder->withDistanceInMeter($distanceInMeter);
        }
        if ($movingTime instanceof Seconds) {
            $builder = $builder->withMovingTime($movingTime);
        }

        $this->assertEquals($expectedResult, $builder->build()->getMovingTimeFormatted());
    }

    #[DataProvider('provideIsDeletableIn')]
    public function testIsDeletableIn(GearType $gearType, ImportMode $importMode, bool $expectedResult): void
    {
        $this->assertSame(
            $expectedResult,
            GearBuilder::fromDefaults()->withGearType($gearType)->build()->isDeletableIn($importMode),
        );
    }

    /**
     * @return iterable<string, array{GearType, ImportMode, bool}>
     */
    public static function provideIsDeletableIn(): iterable
    {
        yield 'custom gear in Strava API mode' => [GearType::CUSTOM, ImportMode::STRAVA_API, true];
        yield 'custom gear in files mode' => [GearType::CUSTOM, ImportMode::FILES, true];
        yield 'imported gear in Strava API mode' => [GearType::IMPORTED, ImportMode::STRAVA_API, false];
        yield 'imported gear in files mode' => [GearType::IMPORTED, ImportMode::FILES, true];
    }

    public function testGetMovingTimeInHours(): void
    {
        $gear = GearBuilder::fromDefaults()
            ->withMovingTime(Seconds::from(7200))
            ->build();

        $this->assertEquals(2.0, $gear->getMovingTimeInHours()->toFloat());
    }

    #[DataProvider('provideAverageDistance')]
    public function testGetAverageDistance(Meter $distanceInMeter, ?int $numberOfActivities, Kilometer $expectedResult): void
    {
        $builder = GearBuilder::fromDefaults()->withDistanceInMeter($distanceInMeter);
        if (null !== $numberOfActivities) {
            $builder = $builder->withNumberOfActivities($numberOfActivities);
        }

        $this->assertEquals($expectedResult, $builder->build()->getAverageDistance());
    }

    #[DataProvider('provideAverageSpeed')]
    public function testGetAverageSpeed(Meter $distanceInMeter, ?Seconds $movingTime, KmPerHour $expectedResult): void
    {
        $builder = GearBuilder::fromDefaults()->withDistanceInMeter($distanceInMeter);
        if ($movingTime instanceof Seconds) {
            $builder = $builder->withMovingTime($movingTime);
        }

        $this->assertEquals($expectedResult, $builder->build()->getAverageSpeed());
    }

    #[DataProvider('provideRelativeCostPerHour')]
    public function testGetRelativeCostPerHour(?Seconds $movingTime, ?Money $purchasePrice, ?Money $expectedResult): void
    {
        $builder = GearBuilder::fromDefaults()->withPurchasePrice($purchasePrice);
        if ($movingTime instanceof Seconds) {
            $builder = $builder->withMovingTime($movingTime);
        }
        $gear = $builder->build();

        if (!$expectedResult instanceof Money) {
            $this->assertNull($gear->getRelativeCostPerHour());

            return;
        }

        $this->assertEquals($expectedResult, $gear->getRelativeCostPerHour());
    }

    #[DataProvider('provideRelativeCostPerWorkout')]
    public function testGetRelativeCostPerWorkout(?int $numberOfActivities, ?Money $purchasePrice, ?Money $expectedResult): void
    {
        $builder = GearBuilder::fromDefaults()->withPurchasePrice($purchasePrice);
        if (null !== $numberOfActivities) {
            $builder = $builder->withNumberOfActivities($numberOfActivities);
        }
        $gear = $builder->build();

        if (!$expectedResult instanceof Money) {
            $this->assertNull($gear->getRelativeCostPerWorkout());

            return;
        }

        $this->assertEquals($expectedResult, $gear->getRelativeCostPerWorkout());
    }

    /**
     * @return iterable<string, array{?Meter, ?Seconds, string}>
     */
    public static function provideMovingTimeFormatted(): iterable
    {
        yield 'with moving time' => [Meter::from(10000), Seconds::from(3661), '1h 1m'];
        yield 'with zero moving time' => [null, null, '0m'];
    }

    /**
     * @return iterable<string, array{Meter, ?int, Kilometer}>
     */
    public static function provideAverageDistance(): iterable
    {
        yield 'with activities' => [Meter::from(30000), 3, Kilometer::from(10)];
        yield 'with zero activities' => [Meter::from(30000), null, Kilometer::zero()];
    }

    /**
     * @return iterable<string, array{Meter, ?Seconds, KmPerHour}>
     */
    public static function provideAverageSpeed(): iterable
    {
        yield 'with moving time' => [Meter::from(10000), Seconds::from(3600), KmPerHour::from(10)];
        yield 'with zero moving time' => [Meter::from(10000), null, KmPerHour::zero()];
    }

    public function testItRecordsGearWasAddedOnCreate(): void
    {
        $this->assertCount(1, GearBuilder::fromDefaults()->buildAsNewlyCreated()->getRecordedEvents());
    }

    public function testItDoesNotRecordOnHydration(): void
    {
        $this->assertEmpty(GearBuilder::fromDefaults()->build()->getRecordedEvents());
    }

    #[DataProvider('provideUnchangedMutations')]
    public function testItDoesNotRecordWhenNothingChanged(\Closure $mutate): void
    {
        $gear = GearBuilder::fromDefaults()
            ->withName('Existing gear')
            ->withIsRetired(false)
            ->withMediaItemId(MediaItemId::fromUnprefixed('bike'))
            ->withPurchasePrice(Money::EUR(10000))
            ->build();

        $this->assertEmpty($mutate($gear)->getRecordedEvents());
    }

    #[DataProvider('provideChangedMutations')]
    public function testItRecordsGearWasUpdatedOnlyOnceWhenSomethingChanged(\Closure $mutate): void
    {
        $gear = GearBuilder::fromDefaults()
            ->withName('Existing gear')
            ->withIsRetired(false)
            ->withMediaItemId(MediaItemId::fromUnprefixed('bike'))
            ->withPurchasePrice(Money::EUR(10000))
            ->build();

        $this->assertCount(1, $mutate($gear)->getRecordedEvents());
    }

    public function testItDoesNotRecordWhenTheActivityTypesAreEnriched(): void
    {
        $gear = GearBuilder::fromDefaults()->build();

        $this->assertEmpty($gear->withActivityTypes(ActivityTypes::empty())->getRecordedEvents());
    }

    /**
     * @return iterable<string, array{\Closure}>
     */
    public static function provideUnchangedMutations(): iterable
    {
        yield 'name' => [fn (Gear $gear): Gear => $gear->withName('Existing gear')];
        yield 'isRetired' => [fn (Gear $gear): Gear => $gear->withIsRetired(false)];
        yield 'mediaItemId' => [fn (Gear $gear): Gear => $gear->withMediaItemId(MediaItemId::fromUnprefixed('bike'))];
        yield 'purchasePrice' => [fn (Gear $gear): Gear => $gear->withPurchasePrice(Money::EUR(10000))];
        yield 'all of them, like a no-op import' => [fn (Gear $gear): Gear => $gear
            ->withName('Existing gear')
            ->withIsRetired(false), ];
    }

    /**
     * @return iterable<string, array{\Closure}>
     */
    public static function provideChangedMutations(): iterable
    {
        yield 'name' => [fn (Gear $gear): Gear => $gear->withName('Renamed gear')];
        yield 'isRetired' => [fn (Gear $gear): Gear => $gear->withIsRetired(true)];
        yield 'mediaItemId' => [fn (Gear $gear): Gear => $gear->withMediaItemId(MediaItemId::fromUnprefixed('other'))];
        yield 'mediaItemId removed' => [fn (Gear $gear): Gear => $gear->withMediaItemId(null)];
        yield 'purchasePrice amount' => [fn (Gear $gear): Gear => $gear->withPurchasePrice(Money::EUR(20000))];
        yield 'purchasePrice currency' => [fn (Gear $gear): Gear => $gear->withPurchasePrice(Money::USD(10000))];
    }

    /**
     * @return iterable<string, array{?Seconds, ?Money, ?Money}>
     */
    public static function provideRelativeCostPerHour(): iterable
    {
        yield 'with moving time' => [Seconds::from(7200), Money::EUR(10000), Money::EUR(5000)];
        yield 'with zero moving time' => [null, Money::EUR(10000), Money::EUR(10000)];
        yield 'without purchase price' => [Seconds::from(7200), null, null];
    }

    /**
     * @return iterable<string, array{?int, ?Money, ?Money}>
     */
    public static function provideRelativeCostPerWorkout(): iterable
    {
        yield 'with activities' => [5, Money::EUR(10000), Money::EUR(2000)];
        yield 'with zero activities' => [null, Money::EUR(10000), Money::EUR(10000)];
        yield 'without purchase price' => [5, null, null];
    }
}
