<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Gate;

use App\Infrastructure\Config\AdminAllowedIpAddresses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class AdminAllowedIpGate implements Gate
{
    public function __construct(
        private AdminAllowedIpAddresses $allowedIps,
    ) {
    }

    public function handle(Request $request): GateDecision
    {
        if ($this->allowedIps->isEmpty()) {
            return GateDecision::defer();
        }

        $path = $request->getPathInfo();
        if ('/admin' !== $path && !str_starts_with($path, '/admin/')) {
            return GateDecision::defer();
        }

        if ($this->allowedIps->contains($request->getClientIp())) {
            // Only the IP check passed, the other gates still get to decide.
            return GateDecision::defer();
        }

        throw new NotFoundHttpException('Not found');
    }
}
