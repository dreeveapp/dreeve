<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\WeeklyStats\WeeklyStatsWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class WeeklyStatsWidgetTest extends ContainerTestCase
{
    private WeeklyStatsWidget $widget;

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
        yield 'missing "weeksToDisplay" key' => [WidgetConfiguration::empty(), 'Configuration item "weeksToDisplay" is required for WeeklyStatsWidget.'];

        $config = WidgetConfiguration::empty()->add('weeksToDisplay', '52');
        yield 'invalid "weeksToDisplay" key' => [$config, 'Configuration item "weeksToDisplay" must be an integer.'];

        $config = WidgetConfiguration::empty()->add('weeksToDisplay', 0);
        yield 'too small "weeksToDisplay" key' => [$config, 'Configuration item "weeksToDisplay" must be set to a value of 1 or greater.'];

        $config = WidgetConfiguration::empty()->add('weeksToDisplay', 52);
        yield 'missing "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" is required for WeeklyStatsWidget.'];

        $config = WidgetConfiguration::empty()
            ->add('weeksToDisplay', 52)
            ->add('metricsDisplayOrder', 'invalid');
        yield 'invalid "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" must be an array.'];

        $config = WidgetConfiguration::empty()
            ->add('weeksToDisplay', 52)
            ->add('metricsDisplayOrder', [1, 2, 3, 4]);
        yield 'invalid number of items in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" must contain all 3 metrics.'];

        $config = WidgetConfiguration::empty()
            ->add('weeksToDisplay', 52)
            ->add('metricsDisplayOrder', ['test', 2, 3]);
        yield 'invalid value in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" contains invalid value "test".'];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->widget = $this->getContainer()->get(WeeklyStatsWidget::class);
    }
}
