<?php

declare(strict_types=1);

namespace App\Infrastructure\Measurement;

interface ConvertableToUnitSystem extends Unit
{
    public function toUnitSystem(UnitSystem $unitSystem): Unit;
}
