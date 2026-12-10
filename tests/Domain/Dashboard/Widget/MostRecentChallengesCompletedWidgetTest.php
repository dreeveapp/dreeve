<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\DashboardWidgetId;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Domain\Dashboard\Widget\MostRecentChallengesCompletedWidget;
use App\Domain\Dashboard\Widget\WidgetConfiguration;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MostRecentChallengesCompletedWidgetTest extends ContainerTestCase
{
    private MostRecentChallengesCompletedWidget $widget;

    public function testItShouldRenderNull(): void
    {
        $this->assertNull($this->widget->render(
            dashboardWidgetId: DashboardWidgetId::fromUnprefixed('test'),
            now: SerializableDateTime::fromString('2025-12-02'),
            configuration: WidgetConfiguration::empty()
        ));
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
        yield 'missing "numberOfChallengesToDisplay" key' => [WidgetConfiguration::empty(), 'Configuration item "numberOfChallengesToDisplay" is required for MostRecentChallengesCompletedWidget.'];
        $config = WidgetConfiguration::empty()
            ->add('numberOfChallengesToDisplay', 'lol');
        yield 'invalid "numberOfChallengesToDisplay" key' => [$config, 'Configuration item "numberOfChallengesToDisplay" must be an integer.'];
        $config = WidgetConfiguration::empty()
            ->add('numberOfChallengesToDisplay', 0);
        yield 'too small "numberOfChallengesToDisplay" key' => [$config, 'Configuration item "numberOfChallengesToDisplay" must be set to a value of 1 or greater.'];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->widget = $this->getContainer()->get(MostRecentChallengesCompletedWidget::class);
    }
}
