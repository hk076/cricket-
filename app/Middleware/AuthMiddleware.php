<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Identity-Only Authentication Middleware.
 * Verifies the authenticated user session against user_sessions (expiration,
 * idle timeout, revocation) and confirms users.status === 'active'.
 *
 * Intentionally does NOT check organization membership or roles; those live
 * exclusively inside TenantMiddleware and PermissionMiddleware.
 */
final class AuthMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        $userId = Session::get('auth_user_id');
        $rawToken = Session::get('auth_session_token');

        if (!is_int($userId) || $userId <= 0 || !is_string($rawToken) || strlen($rawToken) < 32) {
            return $this->unauthenticated($request, 'Authentication required.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT s.id AS session_id, s.expires_at, s.last_activity_at, s.revoked_at,
                    u.id AS user_id, u.status AS user_status
             FROM user_sessions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.session_token_hash = :hash
               AND s.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([
            ':hash'    => $tokenHash,
            ':user_id' => $userId,
        ]);
        $row = $stmt->fetch();

        if (!$row || $row['revoked_at'] !== null) {
            Session::destroy();
            return $this->unauthenticated($request, 'Session is invalid or has been signed out.');
        }

        if ((string) $row['user_status'] !== 'active') {
            Session::destroy();
            return $this->unauthenticated($request, 'Your account is not active.');
        }

        $now = utc_now();
        if ((string) $row['expires_at'] <= $now) {
            $rev = $pdo->prepare('UPDATE user_sessions SET revoked_at = :now WHERE id = :id');
            $rev->execute([':now' => $now, ':id' => (int) $row['session_id']]);
            Session::destroy();
            return $this->unauthenticated($request, 'Your session has expired. Please sign in again.');
        }

        // Enforce idle timeout
        $idleTtl = (int) Config::get('security.auth.session_idle_ttl', 1800);
        $lastActiveTs = strtotime((string) $row['last_activity_at'] . ' UTC');
        if ($idleTtl > 0 && $lastActiveTs !== false && (time() - $lastActiveTs) > $idleTtl) {
            $rev = $pdo->prepare('UPDATE user_sessions SET revoked_at = :now WHERE id = :id');
            $rev->execute([':now' => $now, ':id' => (int) $row['session_id']]);
            Session::destroy();
            return $this->unauthenticated($request, 'Session expired due to inactivity. Please sign in again.');
        }

        // Refresh last_activity_at
        $touch = $pdo->prepare('UPDATE user_sessions SET last_activity_at = :now WHERE id = :id');
        $touch->execute([':now' => $now, ':id' => (int) $row['session_id']]);

        return $next($request);
    }

    private function unauthenticated(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return Response::json(false, $message, null, [], 401);
        }
        Session::configure();
        Session::flash('warning', $message);
        return Response::redirect('/login');
    }
}
