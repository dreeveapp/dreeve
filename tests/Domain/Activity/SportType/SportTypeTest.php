<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\SportType;

use App\Domain\Activity\SportType\SportType;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Measurement\Velocity\Pace;
use App\Infrastructure\Measurement\Velocity\VelocityUnit;
use App\Tests\ContainerTestCase;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Contracts\Translation\TranslatorInterface;

class SportTypeTest extends ContainerTestCase
{
    use MatchesSnapshots;

    public function testGetTemplateName(): void
    {
        $snapshot = [];
        foreach (SportType::cases() as $sportType) {
            $snapshot[$sportType->value] = $sportType->getTemplateName();
        }
        $this->assertMatchesJsonSnapshot($snapshot);
    }

    public function testGetVelocityDisplayPreference(): void
    {
        $snapshot = [];
        foreach (SportType::cases() as $sportType) {
            $snapshot[$sportType->value] = $sportType->getVelocityDisplayPreference()::class;

            $this->assertInstanceOf($sportType->getVelocityDisplayPreference()::class, $sportType->toDisplayVelocity(KmPerHour::from(10)));
            $this->assertSame($sportType->getVelocityDisplayPreference() instanceof Pace, $sportType->displaysPace());
            $this->assertSame($sportType->getVelocityDisplayPreference() instanceof Pace, $sportType->getVelocityUnit()->isPace());
        }
        $this->assertMatchesJsonSnapshot($snapshot);

        $this->assertEquals(KmPerHour::from(10)->toMetersPerSecond()->toSecPerKm(), SportType::RUN->toDisplayVelocity(KmPerHour::from(10)));
        $this->assertEquals(KmPerHour::from(10)->toMetersPerSecond()->toSecPerKm()->toSecPer100Meter(), SportType::POOL_SWIM->toDisplayVelocity(KmPerHour::from(10)));
        $this->assertEquals(KmPerHour::from(10)->toKnots(), SportType::SAIL->toDisplayVelocity(KmPerHour::from(10)));

        $this->assertSame(VelocityUnit::KM_PER_HOUR, SportType::RIDE->getVelocityUnit());
        $this->assertSame(VelocityUnit::KNOT, SportType::SAIL->getVelocityUnit());
        $this->assertSame(VelocityUnit::SEC_PER_KM, SportType::RUN->getVelocityUnit());
        $this->assertSame(VelocityUnit::SEC_PER_100_METER, SportType::POOL_SWIM->getVelocityUnit());
    }

    public function testSupportsShiftingStats(): void
    {
        $this->assertEqualsCanonicalizing(
            [
                SportType::RIDE,
                SportType::MOUNTAIN_BIKE_RIDE,
                SportType::GRAVEL_RIDE,
                SportType::E_BIKE_RIDE,
                SportType::E_MOUNTAIN_BIKE_RIDE,
                SportType::VELO_MOBILE,
            ],
            array_values(array_filter(SportType::cases(), fn (SportType $sportType): bool => $sportType->supportsShiftingStats())),
        );
    }

    public function testSupportsSplits(): void
    {
        $this->assertEqualsCanonicalizing(
            [
                SportType::RUN,
                SportType::TRAIL_RUN,
                SportType::VIRTUAL_RUN,
                SportType::WALK,
                SportType::HIKE,
                SportType::POOL_SWIM,
                SportType::OPEN_WATER_SWIM,
            ],
            array_values(array_filter(SportType::cases(), fn (SportType $sportType): bool => $sportType->supportsSplits())),
        );
    }

    public function testGetDisplaySymbols(): void
    {
        $snapshot = [];
        foreach (SportType::cases() as $sportType) {
            foreach (UnitSystem::cases() as $unitSystem) {
                $snapshot[$sportType->value][$unitSystem->value] = [
                    'distance' => $sportType->distanceSymbol($unitSystem),
                    'speed' => $sportType->speedSymbol($unitSystem),
                    'distancePrecision' => $sportType->getDistancePrecision(),
                ];
            }
        }
        $this->assertMatchesJsonSnapshot($snapshot);

        $this->assertSame('km/h', SportType::RIDE->getVelocityUnit()->symbol(UnitSystem::METRIC));
        $this->assertSame('mph', SportType::RIDE->getVelocityUnit()->symbol(UnitSystem::IMPERIAL));
        $this->assertSame('kn', SportType::SAIL->getVelocityUnit()->symbol(UnitSystem::IMPERIAL));
        $this->assertSame('/km', SportType::RUN->getVelocityUnit()->symbol(UnitSystem::METRIC));
        $this->assertSame('/mi', SportType::RUN->getVelocityUnit()->symbol(UnitSystem::IMPERIAL));
        $this->assertSame('/100m', SportType::POOL_SWIM->getVelocityUnit()->symbol(UnitSystem::IMPERIAL));
    }

    public function testGetTranslations(): void
    {
        $snapshot = [];
        foreach (SportType::cases() as $sportType) {
            $snapshot[$sportType->value] = $sportType->trans($this->getContainer()->get(TranslatorInterface::class));
        }
        $this->assertMatchesJsonSnapshot($snapshot);
    }

    public function testGetSingularTranslations(): void
    {
        $snapshot = [];
        foreach (SportType::cases() as $sportType) {
            $snapshot[$sportType->value] = $sportType->transSingular($this->getContainer()->get(TranslatorInterface::class));
        }
        $this->assertMatchesJsonSnapshot($snapshot);
    }
}
