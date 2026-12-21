<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Multi-Tenant Organization Data Access Layer.
 *
 * Every tenant-scoped method requires an explicit server-verified $organizationId
 * and filters WHERE organization_id = :org_id to prevent cross-tenant IDOR.
 */
final class OrganizationRepository
{
    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT o.id, o.uuid, o.name, o.slug, o.email, o.phone, o.logo_path, o.timezone, o.status,
                    r.slug AS role_slug, r.name AS role_name, om.status AS member_status, om.joined_at
             FROM organization_members om
             INNER JOIN organizations o ON o.id = om.organization_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.user_id = :user_id
               AND om.status = \'active\'
             ORDER BY o.name ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findByIdScoped(int $organizationId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, slug, email, phone, logo_path, timezone, status, settings_json, created_at, updated_at
             FROM organizations
             WHERE id = :org_id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByUuidForPlatform(string $organizationUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, slug, email, phone, logo_path, timezone, status, created_at, updated_at
             FROM organizations
             WHERE uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $organizationUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAllForPlatform(): array
    {
        $stmt = Database::connection()->query(
            'SELECT o.id, o.uuid, o.name, o.slug, o.email, o.timezone, o.status, o.created_at,
                    (SELECT COUNT(*) FROM organization_members om WHERE om.organization_id = o.id AND om.status = \'active\') AS member_count
             FROM organizations o
             ORDER BY o.created_at DESC'
        );
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function slugExists(string $slug): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM organizations WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAssignableOrgRoles(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, slug, name, description
             FROM roles
             WHERE scope = \'organization\'
             ORDER BY id ASC'
        );
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    /** @return array<string, mixed>|null */
    public function findOrgRoleBySlug(string $slug): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, slug, name, scope
             FROM roles
             WHERE slug = :slug AND scope = \'organization\'
             LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listMembers(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT om.uuid AS member_uuid, om.status AS member_status, om.joined_at, om.created_at,
                    u.uuid AS user_uuid, u.full_name, u.email, u.status AS user_status,
                    r.slug AS role_slug, r.name AS role_name
             FROM organization_members om
             INNER JOIN users u ON u.id = om.user_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
             ORDER BY om.created_at ASC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findMemberByUuid(int $organizationId, string $memberUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT om.id, om.uuid, om.organization_id, om.user_id, om.role_id, om.status, r.slug AS role_slug
             FROM organization_members om
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
               AND om.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $memberUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function countActiveOwners(int $organizationId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*)
             FROM organization_members om
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
               AND om.status = \'active\'
               AND r.slug = \'org_owner\''
        );
        $stmt->execute([':org_id' => $organizationId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int, array<string, mixed>> */
    public function listPendingInvitations(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.uuid, i.email, r.slug AS role_slug, r.name AS role_name, i.expires_at, i.created_at
             FROM organization_invitations i
             INNER JOIN roles r ON r.id = i.role_id
             WHERE i.organization_id = :org_id
               AND i.accepted_at IS NULL
               AND i.revoked_at IS NULL
               AND i.expires_at > :now
             ORDER BY i.created_at DESC'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':now'    => utc_now(),
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listTenantAuditLogs(int $organizationId, int $limit = 20): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = Database::connection()->prepare(
            'SELECT a.action, a.entity_type, a.entity_id, a.old_values_json, a.new_values_json, a.ip_address, a.created_at,
                    u.full_name AS actor_name, u.email AS actor_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.organization_id = :org_id
             ORDER BY a.created_at DESC
             LIMIT ' . $safeLimit
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPlatformAuditLogs(int $limit = 30): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = Database::connection()->query(
            'SELECT a.action, a.entity_type, a.entity_id, a.organization_id, a.ip_address, a.created_at,
                    u.email AS actor_email, o.name AS organization_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN organizations o ON o.id = a.organization_id
             ORDER BY a.created_at DESC
             LIMIT ' . $safeLimit
        );
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
}
