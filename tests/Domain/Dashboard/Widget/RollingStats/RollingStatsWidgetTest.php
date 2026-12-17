<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget\RollingStats;

use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\RollingStats\RollingStatsWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RollingStatsWidgetTest extends ContainerTestCase
{
    private RollingStatsWidget $widget;

    #[DataProvider('provideInvalidConfig')]
    public function testGuardValidConfigurationItShouldThrow(WidgetConfiguration $config, string $expectedException): void
    {
        $this->expectExceptionObject(new InvalidDashboardLayout($expectedException));
        $this->widget->guardValidConfiguration($config);
    }

    /**
     * @return iterable<string, array{WidgetConfiguration, string}>
     */
    public static function provideInvalidConfig(): iterable
    {
        yield 'missing "rollingWindowInDays" key' => [WidgetConfiguration::empty(), 'Configuration item "rollingWindowInDays" is required for RollingStatsWidget.'];

        $config = WidgetConfiguration::empty()->add('rollingWindowInDays', '7');
        yield 'invalid "rollingWindowInDays" key' => [$config, 'Configuration item "rollingWindowInDays" must be an integer.'];

        $config = WidgetConfiguration::empty()->add('rollingWindowInDays', 1);
        yield 'too small "rollingWindowInDays" key' => [$config, 'Configuration item "rollingWindowInDays" must be set to a value of 2 or greater.'];

        $config = WidgetConfiguration::empty()->add('rollingWindowInDays', 400);
        yield 'too big "rollingWindowInDays" key' => [$config, 'Configuration item "rollingWindowInDays" must be set to a value of 365 or lower.'];

        $config = WidgetConfiguration::empty()->add('rollingWindowInDays', 7);
        yield 'missing "daysToDisplay" key' => [$config, 'Configuration item "daysToDisplay" is required for RollingStatsWidget.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', '365');
        yield 'invalid "daysToDisplay" key' => [$config, 'Configuration item "daysToDisplay" must be an integer.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', 0);
        yield 'too small "daysToDisplay" key' => [$config, 'Configuration item "daysToDisplay" must be set to a value of 1 or greater.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', 365);
        yield 'missing "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" is required for RollingStatsWidget.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', 365)
            ->add('metricsDisplayOrder', 'invalid');
        yield 'invalid "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" must be an array.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', 365)
            ->add('metricsDisplayOrder', [1, 2, 3, 4]);
        yield 'invalid number of items in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" must contain all 3 metrics.'];

        $config = WidgetConfiguration::empty()
            ->add('rollingWindowInDays', 7)
            ->add('daysToDisplay', 365)
            ->add('metricsDisplayOrder', ['test', 2, 3]);
        yield 'invalid value in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" contains invalid value "test".'];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->widget = $this->getContainer()->get(RollingStatsWidget::class);
    }
}
