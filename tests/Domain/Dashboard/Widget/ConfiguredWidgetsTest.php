<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\Widget\ConfiguredWidget;
use App\Domain\Dashboard\Widget\ConfiguredWidgets;
use App\Domain\Dashboard\Widget\Widget;
use App\Domain\Dashboard\Widget\WidgetName;
use App\Infrastructure\KeyValue\Key;
use App\Infrastructure\KeyValue\KeyValue;
use App\Infrastructure\KeyValue\KeyValueStore;
use App\Infrastructure\KeyValue\Value;
use App\Infrastructure\Serialization\Json;
use App\Tests\ContainerTestCase;

class ConfiguredWidgetsTest extends ContainerTestCase
{
    public function testItYieldsConfiguredWidgetsWithMergedConfiguration(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-fixed', 'widget' => 'gearStats', 'width' => 50, 'config' => ['includeRetiredGear' => false]],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertCount(1, $configuredWidgets);
        $configuredWidget = $configuredWidgets[0];
        $this->assertSame('dashboardWidget-fixed', (string) $configuredWidget->getId());
        $this->assertSame('gearStats', (string) $configuredWidget->getName());
        $this->assertSame('Total hours spent per gear', $configuredWidget->getLabel());
        $this->assertSame(50, $configuredWidget->getWidth());
        $this->assertTrue($configuredWidget->isConfigurable());
        $this->assertFalse($configuredWidget->getConfiguration()->get('includeRetiredGear'));
        $this->assertSame([], $configuredWidget->getConfiguration()->get('restrictToSportTypes'));
    }

    public function testAWidgetWithoutATitleOrConfigurationIsNotConfigurable(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'introText', 'width' => 66],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertCount(1, $configuredWidgets);
        $this->assertFalse($configuredWidgets[0]->hasConfigurableTitle());
        $this->assertNull($configuredWidgets[0]->getConfigurationTemplate());
        $this->assertFalse($configuredWidgets[0]->isConfigurable());
    }

    public function testAWidgetWithoutItsOwnConfigurationIsStillConfigurableThroughItsTitle(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'eddington', 'width' => 33],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertCount(1, $configuredWidgets);
        $this->assertTrue($configuredWidgets[0]->hasConfigurableTitle());
        $this->assertNull($configuredWidgets[0]->getConfigurationTemplate());
        $this->assertTrue($configuredWidgets[0]->isConfigurable());
    }

    public function testLabelIsTheConfiguredTitleAndFallsBackToTheWidgetLabel(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'eddington', 'width' => 33],
            ['id' => 'dashboardWidget-2', 'widget' => 'eddington', 'width' => 33, 'config' => ['title' => 'My big rides']],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertSame('Eddington', $configuredWidgets[0]->getLabel());
        $this->assertSame('My big rides', $configuredWidgets[1]->getLabel());
    }

    public function testAdminLabelIsTheConfiguredTitleAndFallsBackToTheWidgetAdminLabel(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'mostRecentActivities', 'width' => 66],
            ['id' => 'dashboardWidget-2', 'widget' => 'mostRecentActivityCards', 'width' => 66],
            ['id' => 'dashboardWidget-3', 'widget' => 'mostRecentActivityCards', 'width' => 66, 'config' => ['title' => 'My latest rides']],
            ['id' => 'dashboardWidget-4', 'widget' => 'eddington', 'width' => 33],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertSame('Most recent activities (list)', $configuredWidgets[0]->getAdminLabel());
        $this->assertSame('Most recent activities', $configuredWidgets[0]->getLabel());
        $this->assertSame('Most recent activities (cards)', $configuredWidgets[1]->getAdminLabel());
        $this->assertSame('Most recent activities', $configuredWidgets[1]->getLabel());
        $this->assertSame('My latest rides', $configuredWidgets[2]->getAdminLabel());
        $this->assertSame('Eddington', $configuredWidgets[3]->getAdminLabel());
    }

    public function testTrainingGoalsWidgetWithoutConfiguredGoalsStillNeedsConfiguration(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'trainingGoals', 'width' => 50, 'config' => ['goals' => []]],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertCount(1, $configuredWidgets);
        $this->assertTrue($configuredWidgets[0]->stillNeedsConfiguration());
    }

    public function testTrainingGoalsWidgetWithConfiguredGoalsDoesNotStillNeedConfiguration(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'trainingGoals', 'width' => 50, 'config' => ['goals' => [
                'weekly' => [
                    ['label' => 'Ride 50km', 'type' => 'distance', 'unit' => 'km', 'goal' => 50, 'sportTypesToInclude' => ['Ride']],
                ],
            ]]],
        ]);

        /** @var ConfiguredWidget[] $configuredWidgets */
        $configuredWidgets = iterator_to_array($this->getContainer()->get(ConfiguredWidgets::class));

        $this->assertCount(1, $configuredWidgets);
        $this->assertFalse($configuredWidgets[0]->stillNeedsConfiguration());
    }

    public function testWhenWidgetDoesNotExists(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'invalid', 'width' => 100],
        ]);

        $this->expectExceptionObject(new \InvalidArgumentException('Dashboard widget "invalid" does not exists.'));
        $this->getContainer()->get(ConfiguredWidgets::class)->getIterator();
    }

    public function testWhenWidgetHasBeenRemoved(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'bestEfforts', 'width' => 100],
        ]);

        $this->assertCount(0, $this->getContainer()->get(ConfiguredWidgets::class)->getIterator());
    }

    public function testFindReturnsTheMatchingWidget(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'introText', 'width' => 66],
            ['id' => 'dashboardWidget-2', 'widget' => 'gearStats', 'width' => 50],
        ]);

        $configuredWidget = $this->getContainer()->get(ConfiguredWidgets::class)->find(DashboardWidgetId::fromString('dashboardWidget-2'));

        $this->assertInstanceOf(ConfiguredWidget::class, $configuredWidget);
        $this->assertSame('dashboardWidget-2', (string) $configuredWidget->getId());
    }

    public function testFindReturnsNullWhenWidgetIsNotInTheLayout(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'introText', 'width' => 66],
        ]);

        $this->assertNull(
            $this->getContainer()->get(ConfiguredWidgets::class)->find(DashboardWidgetId::fromString('dashboardWidget-does-not-exist')),
        );
    }

    public function testGetAvailableWidgetsReturnsCatalogSortedByLabel(): void
    {
        $availableWidgets = $this->getContainer()->get(ConfiguredWidgets::class)->getAvailableWidgets();

        $this->assertArrayHasKey('eddington', $availableWidgets);
        $this->assertArrayHasKey('gearStats', $availableWidgets);

        $labels = array_map(static fn (Widget $widget): string => $widget->getAdminLabel(), $availableWidgets);
        $sorted = $labels;
        uasort($sorted, strcasecmp(...));
        $this->assertSame(array_values($sorted), array_values($labels));
    }

    public function testHasAvailableWidget(): void
    {
        $configuredWidgets = $this->getContainer()->get(ConfiguredWidgets::class);

        $this->assertTrue($configuredWidgets->hasAvailableWidget(WidgetName::fromConfigValue('eddington')));
        $this->assertFalse($configuredWidgets->hasAvailableWidget(WidgetName::fromConfigValue('doesNotExist')));
    }

    public function testGetConfiguredWidgetCountPerType(): void
    {
        $this->saveLayout([
            ['id' => 'dashboardWidget-1', 'widget' => 'introText', 'width' => 66],
            ['id' => 'dashboardWidget-2', 'widget' => 'gearStats', 'width' => 50],
            ['id' => 'dashboardWidget-3', 'widget' => 'gearStats', 'width' => 50],
        ]);

        $this->assertSame(
            ['introText' => 1, 'gearStats' => 2],
            $this->getContainer()->get(ConfiguredWidgets::class)->getConfiguredWidgetCountPerType(),
        );
    }

    /**
     * @param list<array<string, mixed>> $layout
     */
    private function saveLayout(array $layout): void
    {
        /** @var KeyValueStore $keyValueStore */
        $keyValueStore = $this->getContainer()->get(KeyValueStore::class);
        $keyValueStore->save(KeyValue::fromState(
            key: Key::DASHBOARD,
            value: Value::fromString(Json::encode($layout)),
        ));
    }
}
