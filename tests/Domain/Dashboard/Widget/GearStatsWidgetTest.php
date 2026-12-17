<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\GearStatsWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\ProvideTestData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class GearStatsWidgetTest extends ContainerTestCase
{
    use ProvideTestData;

    private GearStatsWidget $widget;

    public function testRenderLeavesOutRetiredGear(): void
    {
        $this->provideFullTestSet();

        $config = WidgetConfiguration::empty()
            ->add('includeRetiredGear', false);

        $render = $this->widget->render(
            dashboardWidgetId: DashboardWidgetId::fromUnprefixed('test'),
            now: SerializableDateTime::fromString('2025-10-16'),
            configuration: $config
        );

        $gearNames = array_unique(array_merge(...array_map(
            static fn (string $options): array => array_column(Json::decode($options)['series'][0]['data'], 'name'),
            new Crawler((string) $render)->filter('[data-echarts-options]')->each(
                static fn (Crawler $chart): string => (string) $chart->attr('data-echarts-options'),
            ),
        )));
        sort($gearNames);

        $this->assertSame(['Retro Race Bike', 'Zwift hub'], $gearNames);
    }

    public function testRenderWhenThereAreNoGears(): void
    {
        $config = WidgetConfiguration::empty()
            ->add('includeRetiredGear', false);

        $render = $this->widget->render(
            dashboardWidgetId: DashboardWidgetId::fromUnprefixed('test'),
            now: SerializableDateTime::fromString('2025-10-16'),
            configuration: $config
        );
        $this->assertNull($render);
    }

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
        yield 'missing "includeRetiredGear" key' => [WidgetConfiguration::empty(), 'Configuration item "includeRetiredGear" is required for GearStatsWidget.'];
        yield 'invalid "includeRetiredGear" key' => [WidgetConfiguration::empty()->add('includeRetiredGear', 'lol'), 'Configuration item "includeRetiredGear" must be a boolean.'];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->widget = $this->getContainer()->get(GearStatsWidget::class);
    }
}
