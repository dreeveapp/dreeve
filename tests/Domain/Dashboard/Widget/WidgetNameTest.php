<?php

declare(strict_types=1);

namespace App\Tests\Domain\Dashboard\Widget;

use App\Domain\Dashboard\Widget\WidgetName;
use PHPUnit\Framework\TestCase;

class WidgetNameTest extends TestCase
{
    public function testActivityIntensityBackwardsCompatibility(): void
    {
        $this->assertSame(
            'activityGrid',
            (string) WidgetName::fromConfigValue('activityIntensity')
        );
    }

    public function testYearlyDistancesBackwardsCompatibility(): void
    {
        $this->assertSame(
            'yearlyStats',
            (string) WidgetName::fromConfigValue('yearlyDistances')
        );
    }

    public function testMostRecentActivitiesWithMapBackwardsCompatibility(): void
    {
        $this->assertSame(
            'mostRecentActivityCards',
            (string) WidgetName::fromConfigValue('mostRecentActivitiesWithMap')
        );
    }
}
