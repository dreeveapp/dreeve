<?php

declare(strict_types=1);

namespace App;

use App\Infrastructure\DependencyInjection\CQRS\RegisterCQRSHandlersPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(
            pass: new RegisterCQRSHandlersPass(),
            priority: 10,
        );
    }
}
