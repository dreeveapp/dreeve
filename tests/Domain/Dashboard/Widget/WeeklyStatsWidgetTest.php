<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\StatsContext;
use App\Domain\Dashboard\Widget\WeeklyStats\WeeklyStatsWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;

class WeeklyStatsWidgetTest extends ContainerTestCase
{
    use MatchesSnapshots;

    private WeeklyStatsWidget $widget;

    public function testRender(): void
    {
        $startDates = ['2024-11-04', '2024-12-30', '2025-01-05', '2025-01-12', '2025-01-18'];
        foreach ($startDates as $index => $startDate) {
            $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
                activity: ActivityBuilder::fromDefaults()
                    ->withActivityId(ActivityId::fromUnprefixed((string) $index))
                    ->withStartDateTime(SerializableDateTime::fromString($startDate.' 10:00:00'))
                    ->withSportType(SportType::RUN)
                    ->withDistance(Kilometer::from(10))
                    ->build(),
                rawData: [],
            ));
        }

        $this->assertMatchesHtmlSnapshot(
            $this->widget->render(
                dashboardWidgetId: DashboardWidgetId::fromUnprefixed('test'),
                now: SerializableDateTime::fromString('2025-01-20 15:00:00'),
                configuration: WidgetConfiguration::empty()
                    ->add('weeksToDisplay', 3)
                    ->add('metricsDisplayOrder', array_map(fn (StatsContext $context) => $context->value, StatsContext::defaultSortingOrder())),
            )
        );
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
