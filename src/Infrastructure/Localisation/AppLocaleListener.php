<?php

declare(strict_types=1);

namespace App\Infrastructure\Localisation;

use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Doctrine\Migrations\DatabaseSchemaCheckConsoleSubscriber;
use App\Infrastructure\Doctrine\Migrations\RequiresUpToDateDatabaseSchema;
use App\Infrastructure\Http\Gate\GateRequestListener;
use Carbon\Carbon;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\EventListener\LocaleListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

final readonly class AppLocaleListener
{
    public function __construct(
        private SettingsRepository $settingsRepository,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    #[AsEventListener(
        event: KernelEvents::REQUEST,
        before: GateRequestListener::class.'::onKernelRequest',
        after: LocaleListener::class.'::onKernelRequest',
    )]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $locale = $this->settingsRepository->appearance()->getLocale();
        $event->getRequest()->setLocale($locale->value);
        $this->localeSwitcher->setLocale($locale->value);
        Carbon::setLocale($locale->value);
    }

    #[AsEventListener(
        event: ConsoleEvents::COMMAND,
        after: DatabaseSchemaCheckConsoleSubscriber::class.'::onConsoleCommand',
    )]
    public function onConsoleCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        if (!$command instanceof Command) {
            return;
        }

        $reflection = new \ReflectionClass($command);
        if ([] === $reflection->getAttributes(RequiresUpToDateDatabaseSchema::class)) {
            return;
        }

        if (!$event->commandShouldRun()) {
            return;
        }

        $locale = $this->settingsRepository->appearance()->getLocale();
        $this->localeSwitcher->setLocale($locale->value);
        Carbon::setLocale($locale->value);
    }
}
