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
 * Mandatory Multi-Tenant Resolution Middleware.
 *
 * Resolves the active organization ONLY from server-side session state
 * verified against active organization_members AND active organizations.
 * NEVER trusts organization_id supplied via URL, GET, POST, JSON, or JS.
 */
final class TenantMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        TenantContext::clear();

        $userId = Session::get('auth_user_id');
        if (!is_int($userId) || $userId <= 0) {
            return $this->deny($request, 401, 'Authentication required.', '/login');
        }

        $activeOrgId = Session::get('auth_org_id');
        if (!is_int($activeOrgId) || $activeOrgId <= 0) {
            return $this->deny($request, 403, 'Select an organization to continue.', '/organizations');
        }

        $pdo = Database::connection();

        // Confirm user identity is still active
        $userStmt = $pdo->prepare('SELECT id, is_super_admin, status FROM users WHERE id = :id LIMIT 1');
        $userStmt->execute([':id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || (string) $user['status'] !== 'active') {
            Session::destroy();
            return $this->deny($request, 403, 'Your account is not active.', '/login');
        }

        // Verify active organization membership & active organization status
        $memStmt = $pdo->prepare(
            'SELECT om.organization_id, o.uuid AS org_uuid, o.name AS org_name,
                    o.status AS org_status, r.id AS role_id, r.slug AS role_slug, r.scope AS role_scope
             FROM organization_members om
             INNER JOIN organizations o ON o.id = om.organization_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.user_id = :user_id
               AND om.organization_id = :org_id
               AND om.status = \'active\'
               AND r.scope = \'organization\'
             LIMIT 1'
        );
        $memStmt->execute([
            ':user_id' => $userId,
            ':org_id'  => $activeOrgId,
        ]);
        $membership = $memStmt->fetch(PDO::FETCH_ASSOC);

        if (!$membership || (string) $membership['org_status'] !== 'active') {
            // Clear invalid stale org selection
            Session::forget('auth_org_id');
            Session::forget('auth_org_uuid');
            Session::forget('auth_org_name');
            return $this->deny($request, 403, 'Unauthorized organization access.', '/organizations');
        }

        // Load strictly organization-scoped permissions (exclude module='platform')
        $permStmt = $pdo->prepare(
            'SELECT p.slug
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :role_id
               AND p.module <> \'platform\''
        );
        $permStmt->execute([':role_id' => (int) $membership['role_id']]);
        $permissions = $permStmt->fetchAll(PDO::FETCH_COLUMN);

        TenantContext::set(
            userId: $userId,
            organizationId: (int) $membership['organization_id'],
            roleSlug: (string) $membership['role_slug'],
            isSuperAdmin: ((int) $user['is_super_admin']) === 1,
            permissions: is_array($permissions) ? array_map('strval', $permissions) : [],
            organizationUuid: (string) $membership['org_uuid'],
            organizationName: (string) $membership['org_name'],
        );

        return $next($request);
    }

    private function deny(Request $request, int $status, string $message, string $redirectPath): Response
    {
        if ($request->expectsJson()) {
            return Response::json(false, $message, null, [], $status);
        }
        Session::flash('warning', $message);
        return Response::redirect($redirectPath);
    }
}
