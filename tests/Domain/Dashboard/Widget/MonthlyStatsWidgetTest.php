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
use App\Domain\Dashboard\Widget\MonthlyStats\MonthlyStatsWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;

class MonthlyStatsWidgetTest extends ContainerTestCase
{
    use MatchesSnapshots;

    private MonthlyStatsWidget $widget;

    public function testRender(): void
    {
        $startDates = ['2022-06-10', '2023-06-10', '2024-06-10', '2025-01-05', '2025-01-18'];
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
                    ->add('yearsToDisplay', 2)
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
        $config = WidgetConfiguration::empty()
            ->add('metricsDisplayOrder', ['distance', 'duration', 'calories']);
        yield 'missing "yearsToDisplay" key' => [$config, 'Configuration item "yearsToDisplay" is required for MonthlyStatsWidget.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 'invalid')
            ->add('metricsDisplayOrder', ['distance', 'duration', 'calories']);
        yield 'invalid "yearsToDisplay" key' => [$config, 'Configuration item "yearsToDisplay" must be an integer.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 0)
            ->add('metricsDisplayOrder', ['distance', 'duration', 'calories']);
        yield 'too small "yearsToDisplay" key' => [$config, 'Configuration item "yearsToDisplay" must be set to a value of 1 or greater.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 5);
        yield 'missing "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" is required for MonthlyStatsWidget.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 5)
            ->add('metricsDisplayOrder', 'invalid');
        yield 'invalid "metricsDisplayOrder" key' => [$config, 'Configuration item "metricsDisplayOrder" must be an array.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 5)
            ->add('metricsDisplayOrder', [1, 2, 3, 4]);
        yield 'invalid number of items in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" must contain all 3 metrics.'];

        $config = WidgetConfiguration::empty()
            ->add('yearsToDisplay', 5)
            ->add('metricsDisplayOrder', ['test', 2, 3]);
        yield 'invalid value in "metricsDisplayOrder"' => [$config, 'Configuration item "metricsDisplayOrder" contains invalid value "test".'];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->widget = $this->getContainer()->get(MonthlyStatsWidget::class);
    }
}
