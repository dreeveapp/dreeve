<?php

declare(strict_types=1);

namespace App;

use App\Infrastructure\DependencyInjection\CQRS\RegisterCQRSHandlersPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    #[\Override]
    public function boot(): void
    {
        if ('prod' === $this->environment) {
            $appSecret = trim((string) ($_ENV['APP_SECRET'] ?? $_SERVER['APP_SECRET'] ?? getenv('APP_SECRET')));

            if (strlen($appSecret) < 32 || 'change-me-to-a-long-random-string' === $appSecret) {
                throw new \RuntimeException('APP_SECRET must be a unique random value of at least 32 characters. Generate one with "openssl rand -hex 32".');
            }
        }

        parent::boot();
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(
            pass: new RegisterCQRSHandlersPass(),
            priority: 10,
        );
    }
}
