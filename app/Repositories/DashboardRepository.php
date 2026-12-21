<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Organizer Dashboard Repository.
 *
 * Every query requires an explicit server-verified $organizationId and strictly
 * filters WHERE organization_id = :org_id. Zero fake or cross-tenant data.
 */
final class DashboardRepository
{
    /** @return array<string, int> */
    public function getOverviewCounts(int $organizationId): array
    {
        $pdo = Database::connection();

        $queries = [
            'total_tournaments'  => 'SELECT COUNT(*) FROM tournaments WHERE organization_id = :org_id',
            'active_tournaments' => 'SELECT COUNT(*) FROM tournaments WHERE organization_id = :org_id AND status IN (\'registration\', \'live\')',
            'upcoming_matches'   => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id AND status IN (\'scheduled\', \'toss\')',
            'live_matches'       => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id AND status IN (\'live\', \'innings_break\', \'super_over\')',
            'total_teams'        => 'SELECT COUNT(*) FROM teams WHERE organization_id = :org_id AND status <> \'archived\'',
            'total_players'      => 'SELECT COUNT(*) FROM players WHERE organization_id = :org_id AND status <> \'archived\'',
            'total_venues'       => 'SELECT COUNT(*) FROM venues WHERE organization_id = :org_id AND status <> \'archived\'',
        ];

        $counts = [];
        foreach ($queries as $key => $sql) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':org_id' => $organizationId]);
            $counts[$key] = (int) $stmt->fetchColumn();
        }

        return $counts;
    }

    /**
     * Fetch tenant-scoped matches with search, status filter, and pagination.
     *
     * @param string[] $statusFilter
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function getMatches(
        int $organizationId,
        array $statusFilter = [],
        string $search = '',
        int $page = 1,
        int $perPage = 10,
        string $orderDir = 'ASC'
    ): array {
        $pdo = Database::connection();
        $where = ['m.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if ($statusFilter !== []) {
            $placeholders = [];
            foreach (array_values($statusFilter) as $i => $st) {
                $ph = ':st_' . $i;
                $placeholders[] = $ph;
                $params[$ph] = $st;
            }
            $where[] = 'm.status IN (' . implode(', ', $placeholders) . ')';
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(t.name LIKE :q1 OR ta.name LIKE :q2 OR tb.name LIKE :q3 OR COALESCE(m.title, \'\') LIKE :q4)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
            $params[':q4'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeOrder = strtoupper($orderDir) === 'DESC' ? 'DESC' : 'ASC';
        $safeLimit = max(1, min(50, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT m.uuid, m.title, m.match_number, m.status, m.scheduled_at_utc,
                       m.completed_at_utc, m.result_summary,
                       t.name AS tournament_name,
                       ta.name AS team_a_name, ta.short_name AS team_a_short,
                       tb.name AS team_b_name, tb.short_name AS team_b_short,
                       v.name AS venue_name
                FROM matches m
                INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
                INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
                INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
                LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
                WHERE {$whereSql}
                ORDER BY COALESCE(m.completed_at_utc, m.scheduled_at_utc, m.created_at) {$safeOrder}
                LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
        ];
    }

    /**
     * Fetch recent organization audit activities with optional search.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRecentActivities(int $organizationId, int $limit = 10): array
    {
        $safeLimit = max(1, min(30, $limit));
        $stmt = Database::connection()->prepare(
            "SELECT a.action, a.entity_type, a.ip_address, a.created_at,
                    u.full_name AS actor_name, u.email AS actor_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.organization_id = :org_id
             ORDER BY a.created_at DESC
             LIMIT {$safeLimit}"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Count records for an upcoming module preview screen (always strictly tenant-scoped).
     */
    public function getModuleRecordCount(int $organizationId, string $module): int
    {
        $map = [
            'tournaments' => 'SELECT COUNT(*) FROM tournaments WHERE organization_id = :org_id',
            'teams'       => 'SELECT COUNT(*) FROM teams WHERE organization_id = :org_id',
            'players'     => 'SELECT COUNT(*) FROM players WHERE organization_id = :org_id',
            'venues'      => 'SELECT COUNT(*) FROM venues WHERE organization_id = :org_id',
            'fixtures'    => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id',
            'matches'     => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id',
            'live-scoring'=> 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id AND status IN (\'live\', \'innings_break\', \'super_over\')',
            'points-table'=> 'SELECT COUNT(*) FROM points_table WHERE organization_id = :org_id',
            'statistics'  => 'SELECT COUNT(*) FROM player_match_statistics WHERE organization_id = :org_id',
            'awards'      => 'SELECT COUNT(*) FROM tournament_awards WHERE organization_id = :org_id',
            'streaming'   => 'SELECT COUNT(*) FROM streaming_links WHERE organization_id = :org_id',
            'scorers'     => 'SELECT COUNT(*) FROM organization_members om INNER JOIN roles r ON r.id = om.role_id WHERE om.organization_id = :org_id AND r.slug IN (\'scorer\', \'assistant_scorer\')',
            'reports'     => 'SELECT COUNT(*) FROM audit_logs WHERE organization_id = :org_id',
        ];

        if (!isset($map[$module])) {
            return 0;
        }
        $stmt = Database::connection()->prepare($map[$module]);
        $stmt->execute([':org_id' => $organizationId]);
        return (int) $stmt->fetchColumn();
    }
}
