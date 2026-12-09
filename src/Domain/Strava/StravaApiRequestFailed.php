<?php

declare(strict_types=1);

namespace App\Domain\Strava;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

final class StravaApiRequestFailed extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?int $statusCode,
        ?\Throwable $previous,
    ) {
        parent::__construct(
            message: $message,
            previous: $previous,
        );
    }

    public static function fromException(ExceptionInterface $exception): self
    {
        if (!$exception instanceof HttpExceptionInterface) {
            return new self(
                message: $exception->getMessage(),
                statusCode: null,
                previous: $exception,
            );
        }

        $response = $exception->getResponse();

        return new self(
            message: $response->getContent(false) ?: $exception->getMessage(),
            statusCode: $response->getStatusCode(),
            previous: $exception,
        );
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }
}
