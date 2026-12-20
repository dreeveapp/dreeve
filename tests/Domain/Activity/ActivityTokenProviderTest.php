<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity;

use App\Application\Countries;
use App\Domain\Activity\ActivityTokenProvider;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\WorkoutType;
use App\Domain\Activity\WorldType;
use App\Domain\Settings\AppearanceSettings;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\Tokenizer\Token;
use App\Infrastructure\Tokenizer\TokenizerContext;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityTokenProviderTest extends TestCase
{
    public function testGetPrefix(): void
    {
        $this->assertSame('activity', $this->buildProvider(UnitSystem::METRIC)->getPrefix());
    }

    public function testGetTokenDefinitions(): void
    {
        foreach ($this->buildProvider(UnitSystem::METRIC)->getTokenDefinitions() as $definition) {
            $this->assertStringStartsWith('[activity:', $definition->getTokenString());
        }
    }

    #[DataProvider('provideMetricTokens')]
    public function testResolve(string $key, string $expectedValue): void
    {
        $this->assertSame(
            $expectedValue,
            $this->buildProvider(UnitSystem::METRIC)->resolve(
                Token::create(
                    prefix: 'activity',
                    key: $key,
                    modifier: null,
                    raw: sprintf('[activity:%s]', $key),
                ),
                $this->buildContext()
            )
        );
    }

    #[DataProvider('provideImperialTokens')]
    public function testResolveWithImperialUnitSystem(string $key, string $expectedValue): void
    {
        $this->assertSame(
            $expectedValue,
            $this->buildProvider(UnitSystem::IMPERIAL)->resolve(
                Token::create(
                    prefix: 'activity',
                    key: $key,
                    modifier: null,
                    raw: sprintf('[activity:%s]', $key),
                ),
                $this->buildContext()
            )
        );
    }

    public function testResolveStartDateWithModifier(): void
    {
        $provider = $this->buildProvider(UnitSystem::METRIC);

        $this->assertSame(
            '10-10-2023',
            $provider->resolve(Token::create(
                prefix: 'activity',
                key: 'start-date',
                modifier: 'd-m-Y',
                raw: sprintf('[activity:%s:%s]', 'start-date', 'd-m-Y'),
            ), $this->buildContext())
        );
        $this->assertSame(
            '14:30',
            $provider->resolve(Token::create(
                prefix: 'activity',
                key: 'start-date',
                modifier: 'H:i',
                raw: sprintf('[activity:%s:%s]', 'start-date', 'H:i'),
            ), $this->buildContext())
        );
    }

    #[DataProvider('provideStartCoordinateTokens')]
    public function testResolveStartCoordinate(string $modifier, string $expectedValue): void
    {
        $context = TokenizerContext::empty()->with(
            ActivityBuilder::fromDefaults()
                ->withRouteGeography(RouteGeography::create([
                    'city' => 'Sheffield',
                    'state' => 'England',
                    'country_code' => 'gb',
                ]))
                ->build()
        );

        $this->assertSame(
            $expectedValue,
            $this->buildProvider(UnitSystem::METRIC)->resolve($this->buildStartCoordinateToken($modifier), $context)
        );
    }

    public function testResolveStartCoordinateWithoutRouteGeography(): void
    {
        $provider = $this->buildProvider(UnitSystem::METRIC);
        $context = TokenizerContext::empty()->with(ActivityBuilder::fromDefaults()->build());

        foreach (['city', 'state', 'country'] as $modifier) {
            $this->assertNull($provider->resolve($this->buildStartCoordinateToken($modifier), $context));
        }
    }

    public function testResolveStartCoordinateStateOfZwiftRide(): void
    {
        $context = TokenizerContext::empty()->with(
            ActivityBuilder::fromDefaults()
                ->withWorldType(WorldType::ZWIFT)
                ->withRouteGeography(RouteGeography::create(['state' => 'new-york']))
                ->build()
        );

        $this->assertSame(
            'New York',
            $this->buildProvider(UnitSystem::METRIC)->resolve($this->buildStartCoordinateToken('state'), $context)
        );
    }

    public function testResolveStartCoordinateStateOfZwiftRideWithRealState(): void
    {
        $context = TokenizerContext::empty()->with(
            ActivityBuilder::fromDefaults()
                ->withWorldType(WorldType::ZWIFT)
                ->withRouteGeography(RouteGeography::create(['state' => 'England']))
                ->build()
        );

        $this->assertSame(
            'England',
            $this->buildProvider(UnitSystem::METRIC)->resolve($this->buildStartCoordinateToken('state'), $context)
        );
    }

    #[DataProvider('provideNullableTokens')]
    public function testResolveReturnsNullForUnsetFields(string $key): void
    {
        $context = TokenizerContext::empty()->with(ActivityBuilder::fromDefaults()->build());

        $this->assertNull(
            $this->buildProvider(UnitSystem::METRIC)->resolve(Token::create(
                prefix: 'activity',
                key: $key,
                modifier: null,
                raw: sprintf('[activity:%s]', $key),
            ), $context)
        );
    }

    public function testResolveReturnsNullForUnknownKey(): void
    {
        $this->assertNull(
            $this->buildProvider(UnitSystem::METRIC)->resolve(
                Token::create(
                    prefix: 'activity',
                    key: 'pizza',
                    modifier: null,
                    raw: sprintf('[activity:%s]', 'pizza'),
                ),
                $this->buildContext()
            )
        );
    }

    public function testResolveReturnsNullWithoutActivityInContext(): void
    {
        $this->assertNull(
            $this->buildProvider(UnitSystem::METRIC)->resolve(
                Token::create(
                    prefix: 'activity',
                    key: 'name',
                    modifier: null,
                    raw: sprintf('[activity:%s]', 'name'),
                ),
                TokenizerContext::empty()
            )
        );
    }

    /**
     * @return list<array{string, string}>
     */
    public static function provideMetricTokens(): array
    {
        return [
            ['name', 'Morning Ride'],
            ['sport-type', 'Ride'],
            ['workout-type', 'Race'],
            ['start-date', '10-10-23'],
            ['distance', '10.0 km'],
            ['elevation', '30 m'],
            ['moving-time', '1:05'],
            ['elapsed-time', '2:05'],
            ['average-speed', '28.5 km/h'],
            ['max-speed', '41.3 km/h'],
            ['average-heart-rate', '140'],
            ['max-heart-rate', '180'],
            ['average-power', '200'],
            ['max-power', '450'],
            ['average-cadence', '85'],
            ['calories', '500'],
            ['device-name', 'Garmin Edge 530'],
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    public static function provideImperialTokens(): array
    {
        return [
            ['distance', '6.2 mi'],
            ['elevation', '98 ft'],
            ['average-speed', '17.7 mph'],
            ['max-speed', '25.7 mph'],
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    public static function provideStartCoordinateTokens(): array
    {
        return [
            ['city', 'Sheffield'],
            ['state', 'England'],
            ['country', 'United Kingdom'],
        ];
    }

    /**
     * @return list<array{string}>
     */
    public static function provideNullableTokens(): array
    {
        return [
            ['workout-type'],
            ['average-heart-rate'],
            ['max-heart-rate'],
            ['average-power'],
            ['max-power'],
            ['average-cadence'],
            ['device-name'],
        ];
    }

    private function buildProvider(UnitSystem $unitSystem): ActivityTokenProvider
    {
        $settingsRepository = $this->createStub(SettingsRepository::class);
        $settingsRepository
            ->method('appearance')
            ->willReturn(AppearanceSettings::fromArray([
                'unitSystem' => $unitSystem->value,
                'dateFormat' => [
                    'short' => 'd-m-y',
                    'normal' => 'd-m-Y',
                ],
                'timeFormat' => 24,
            ]));

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0);

        return new ActivityTokenProvider(
            settingsRepository: $settingsRepository,
            translator: $translator,
            countries: new Countries(
                connection: $this->createStub(Connection::class),
                localeSwitcher: new LocaleSwitcher('en', []),
            ),
        );
    }

    private function buildStartCoordinateToken(string $modifier): Token
    {
        return Token::create(
            prefix: 'activity',
            key: 'start-coordinate',
            modifier: $modifier,
            raw: sprintf('[activity:start-coordinate:%s]', $modifier),
        );
    }

    private function buildContext(): TokenizerContext
    {
        return TokenizerContext::empty()->with(
            ActivityBuilder::fromDefaults()
                ->withName('Morning Ride')
                ->withWorkoutType(WorkoutType::RACE)
                ->withStartDateTime(SerializableDateTime::fromString('2023-10-10 14:30:25'))
                ->withDistance(Kilometer::from(10))
                ->withElevation(Meter::from(30))
                ->withMovingTimeInSeconds(65)
                ->withElapsedTimeInSeconds(125)
                ->withAverageSpeed(KmPerHour::from(28.53))
                ->withMaxSpeed(KmPerHour::from(41.3))
                ->withAverageHeartRate(140)
                ->withMaxHeartRate(180)
                ->withAveragePower(200)
                ->withMaxPower(450)
                ->withAverageCadence(85)
                ->withCalories(500)
                ->withDeviceName('Garmin Edge 530')
                ->build()
        );
    }
}
