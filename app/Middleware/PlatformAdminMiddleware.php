<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use PDO;

/**
 * Strictly guards platform-level administration endpoints.
 * Verifies users.is_super_admin === 1 directly from MySQL on every request.
 */
final class PlatformAdminMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        TenantContext::clear();

        $userId = Session::get('auth_user_id');
        if (!is_int($userId) || $userId <= 0) {
            if ($request->expectsJson()) {
                return Response::json(false, 'Authentication required.', null, [], 401);
            }
            return Response::redirect('/login');
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, is_super_admin, status FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || (string) $user['status'] !== 'active' || (int) $user['is_super_admin'] !== 1) {
            if ($request->expectsJson()) {
                return Response::json(false, 'Forbidden: platform administrator access required.', null, [], 403);
            }
            return new Response('403 Forbidden — Platform administrator access required.', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        TenantContext::set(
            userId: $userId,
            organizationId: null,
            roleSlug: 'super_admin',
            isSuperAdmin: true,
            permissions: [],
        );

        return $next($request);
    }
}
