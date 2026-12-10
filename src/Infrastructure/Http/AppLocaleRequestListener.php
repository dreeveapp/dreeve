<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Http\Gate\GateRequestListener;
use Carbon\Carbon;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\EventListener\LocaleListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

final readonly class AppLocaleRequestListener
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
}
