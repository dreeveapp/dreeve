<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http\Gate;

use App\Infrastructure\Http\Gate\AdminAllowedIpGate;
use App\Infrastructure\Http\Gate\AppHasActivitiesGate;
use App\Infrastructure\Http\Gate\Gate;
use App\Infrastructure\Http\Gate\GateRequestListener;
use App\Infrastructure\Http\Gate\ValidAppSettingsGate;
use App\Infrastructure\Http\Gate\ValidStravaRefreshTokenGate;
use App\Tests\ContainerTestCase;

class GateRegistrationTest extends ContainerTestCase
{
    public function testGatesAreRegisteredInOrder(): void
    {
        /** @var iterable<Gate> $gates */
        $gates = new \ReflectionProperty(GateRequestListener::class, 'gates')->getValue($this->getContainer()->get(GateRequestListener::class));

        $gateClasses = [];
        foreach ($gates as $gate) {
            $gateClasses[] = $gate::class;
        }

        $this->assertSame([
            AdminAllowedIpGate::class,
            ValidStravaRefreshTokenGate::class,
            ValidAppSettingsGate::class,
            AppHasActivitiesGate::class,
        ], $gateClasses);
    }
}
