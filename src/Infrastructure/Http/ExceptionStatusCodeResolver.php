<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Infrastructure\Exception\EntityNotFound;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class ExceptionStatusCodeResolver
{
    public function resolve(\Throwable $exception): int
    {
        return match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof EntityNotFound => Response::HTTP_NOT_FOUND,
            $exception instanceof \InvalidArgumentException,
            $exception instanceof BadRequestException => Response::HTTP_BAD_REQUEST,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
    }
}
