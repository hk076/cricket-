<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;

final class PermissionMiddleware
{
    public function __construct(private readonly string $permission) {}

    public function handle(Request $request, callable $next): Response
    {
        $allowed = str_starts_with($this->permission, 'platform.')
            ? TenantContext::hasPlatformPermission($this->permission)
            : TenantContext::hasPermission($this->permission);

        if (!$allowed) {
            if ($request->expectsJson()) {
                return Response::json(false, 'Forbidden: insufficient permissions.', null, [], 403);
            }
            return new Response('403 Forbidden — Insufficient permissions.', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $next($request);
    }
}
