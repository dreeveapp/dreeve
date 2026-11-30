<?php

declare(strict_types=1);

namespace App\Infrastructure\DependencyInjection\Mutex;

use App\Infrastructure\Mutex\LockName;
use App\Infrastructure\Mutex\Mutex;
use Symfony\Component\DependencyInjection\Attribute\AutowireInline;

/**
 * @codeCoverageIgnore
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class WithMutex extends AutowireInline
{
    public function __construct(LockName $lockName)
    {
        parent::__construct(
            class: Mutex::class,
            arguments: ['$lockName' => $lockName],
        );
    }
}
