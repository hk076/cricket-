<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Venue Data Access Layer.
 *
 * Every query strictly filters by server-verified $organizationId.
 */
final class VenueRepository
{
    /** @return array{items: array<int, array<string, mixed>>, total: int} */
    public function list(
        int $organizationId,
        string $search = '',
        string $status = 'all',
        int $page = 1,
        int $perPage = 12
    ): array {
        $pdo = Database::connection();
        $where = ['v.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if ($status !== '' && $status !== 'all') {
            $where[] = 'v.status = :status';
            $params[':status'] = $status;
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(v.name LIKE :q1 OR COALESCE(v.city, \'\') LIKE :q2 OR COALESCE(v.state, \'\') LIKE :q3)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeLimit = max(1, min(50, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM venues v WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT v.id, v.uuid, v.name, v.city, v.state, v.country, v.address,
                       v.pitch_type, v.capacity, v.status, v.created_at, v.updated_at,
                       (SELECT COUNT(*) FROM matches m WHERE m.organization_id = v.organization_id AND m.venue_id = v.id) AS matches_count
                FROM venues v
                WHERE {$whereSql}
                ORDER BY v.name ASC
                LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listAllActive(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, city, state, pitch_type, capacity
             FROM venues
             WHERE organization_id = :org_id
               AND status = \'active\'
             ORDER BY name ASC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(int $organizationId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, organization_id, name, city, state, country, address,
                    pitch_type, capacity, status, created_at, updated_at
             FROM venues
             WHERE organization_id = :org_id
               AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $organizationId, int $venueId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, organization_id, name, city, state, country, address,
                    pitch_type, capacity, status
             FROM venues
             WHERE organization_id = :org_id
               AND id = :id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':id' => $venueId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function nameExists(int $organizationId, string $name, ?int $excludeId = null): bool
    {
        $sql = 'SELECT 1 FROM venues WHERE organization_id = :org_id AND LOWER(name) = LOWER(:name)';
        $params = [':org_id' => $organizationId, ':name' => $name];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    public function countMatches(int $organizationId, int $venueId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id AND venue_id = :vid'
        );
        $stmt->execute([':org_id' => $organizationId, ':vid' => $venueId]);
        return (int) $stmt->fetchColumn();
    }
}
