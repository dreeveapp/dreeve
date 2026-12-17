<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\ChallengeConsistencyWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ChallengeConsistencyWidgetTest extends ContainerTestCase
{
    private ChallengeConsistencyWidget $widget;

    public function testGuardValidConfigurationWithValidConfigItShouldNotThrow(): void
    {
        $this->expectNotToPerformAssertions();
        $this->widget->guardValidConfiguration($this->widget->getDefaultConfiguration());
    }

    public function testGuardValidConfigurationItShouldThrow(): void
    {
        $configuration = WidgetConfiguration::empty()
            ->add('monthsToDisplay', 24)
            ->add('challenges', [
                ['label' => 'Ride', 'type' => 'distance', 'unit' => 'km', 'goal' => 200, 'sportTypesToInclude' => ['lol']],
            ]);

        $this->expectExceptionObject(new InvalidDashboardLayout('"lol" is not a valid sport type'));
        $this->widget->guardValidConfiguration($configuration);
    }

    #[DataProvider('provideInvalidMonthsToDisplayConfigurations')]
    public function testGuardValidConfigurationForMonthsToDisplayItShouldThrow(WidgetConfiguration $configuration, string $expectedMessage): void
    {
        $this->expectExceptionObject(new InvalidDashboardLayout($expectedMessage));
        $this->widget->guardValidConfiguration($configuration);
    }

    public static function provideInvalidMonthsToDisplayConfigurations(): \Generator
    {
        yield 'missing "monthsToDisplay" key' => [
            WidgetConfiguration::empty(),
            'Configuration item "monthsToDisplay" is required for ChallengeConsistencyWidget.',
        ];
        yield 'invalid "monthsToDisplay" key' => [
            WidgetConfiguration::empty()->add('monthsToDisplay', '24'),
            'Configuration item "monthsToDisplay" must be an integer.',
        ];
        yield 'too small "monthsToDisplay" key' => [
            WidgetConfiguration::empty()->add('monthsToDisplay', 0),
            'Configuration item "monthsToDisplay" must be set to a value of 1 or greater.',
        ];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->widget = $this->getContainer()->get(ChallengeConsistencyWidget::class);
    }
}
