<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KernelTest extends TestCase
{
    /** @var array<mixed> */
    private array $env;
    /** @var array<mixed> */
    private array $server;

    #[DataProvider('provideWeakAppSecrets')]
    public function testBootWithWeakAppSecretInProd(string $appSecret): void
    {
        $_ENV['APP_SECRET'] = $appSecret;
        $_SERVER['APP_SECRET'] = $appSecret;

        $this->expectExceptionObject(new \RuntimeException(
            'APP_SECRET must be a unique random value of at least 32 characters. Generate one with "openssl rand -hex 32".'
        ));

        new Kernel(environment: 'prod', debug: false)->boot();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWeakAppSecrets(): iterable
    {
        yield 'empty' => [''];
        yield 'k8s placeholder' => ['CHANGE-ME'];
        yield 'too short' => [str_repeat('a', 31)];
        yield 'too short once trimmed' => ['  '.str_repeat('a', 31).'  '];
        yield 'documented placeholder' => ['change-me-to-a-long-random-string'];
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->env = $_ENV;
        $this->server = $_SERVER;
    }

    #[\Override]
    protected function tearDown(): void
    {
        $_ENV = $this->env;
        $_SERVER = $this->server;
    }
}
