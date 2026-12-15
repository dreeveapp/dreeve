<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response;

use App\Infrastructure\Config\PlatformEnvironment;
use App\Infrastructure\Http\ExceptionStatusCodeResolver;
use App\Infrastructure\Http\ServerErrorLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

final readonly class ErrorResponseExceptionListener
{
    public function __construct(
        private PlatformEnvironment $platformEnvironment,
        private Environment $twig,
        private ServerErrorLogger $serverErrorLogger,
        private ExceptionStatusCodeResolver $exceptionStatusCodeResolver,
    ) {
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -32)]
    public function onKernelException(ExceptionEvent $event): void
    {
        // Symfony's own error page carries the stack trace.
        if (PlatformEnvironment::DEV === $this->platformEnvironment) {
            return;
        }

        $exception = $event->getThrowable();
        $statusCode = $this->exceptionStatusCodeResolver->resolve($exception);

        $errorReference = $this->serverErrorLogger->log(
            exception: $exception,
            statusCode: $statusCode,
            request: $event->getRequest()
        );

        $path = $event->getRequest()->getPathInfo();
        $response = str_starts_with($path, '/api/internal/') || str_starts_with($path, '/badge/')
            ? new Response('')
            : new HtmlResponse($this->twig->render('html/error/error.html.twig', [
                'statusCode' => $statusCode,
                'errorReference' => $errorReference,
            ]));
        $response->setStatusCode($statusCode);

        if ($exception instanceof HttpExceptionInterface) {
            $response->headers->add($exception->getHeaders());
        }

        $event->allowCustomResponseCode();
        $event->setResponse($response);
    }
}
