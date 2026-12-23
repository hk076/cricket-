<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Scorers & Reports Data Access Layer.
 */
final class OperationsRepository
{
    /** @return array<int, array<string, mixed>> */
    public function listOrganizationScorers(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT u.id AS user_id, u.full_name, u.email, r.slug AS role_slug, r.name AS role_name,
                    om.status AS member_status, om.joined_at,
                    (SELECT COUNT(*) FROM match_officials mo
                     WHERE mo.organization_id = om.organization_id
                       AND mo.user_id = u.id
                       AND mo.official_role IN ('primary_scorer', 'assistant_scorer')) AS assigned_matches
             FROM organization_members om
             INNER JOIN users u ON u.id = om.user_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
               AND om.status = 'active'
               AND r.slug IN ('org_owner', 'org_admin', 'tournament_manager', 'scorer', 'assistant_scorer')
             ORDER BY FIELD(r.slug, 'scorer', 'assistant_scorer', 'tournament_manager', 'org_admin', 'org_owner'),
                      u.full_name ASC"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchScorerAssignments(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT m.uuid AS match_uuid, m.match_number, m.status, m.scheduled_at_utc,
                    t.name AS tournament_name,
                    ta.short_name AS team_a_short, tb.short_name AS team_b_short,
                    mo.uuid AS official_uuid, mo.official_role, mo.official_name, mo.user_id
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN match_officials mo
                    ON mo.organization_id = m.organization_id
                   AND mo.match_id = m.id
                   AND mo.official_role IN ('primary_scorer', 'assistant_scorer')
             WHERE m.organization_id = :org_id
               AND m.status NOT IN ('abandoned')
             ORDER BY FIELD(m.status, 'live', 'super_over', 'innings_break', 'toss', 'scheduled', 'postponed', 'completed', 'tied', 'no_result'),
                      COALESCE(m.scheduled_at_utc, m.created_at) DESC
             LIMIT 100"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, int> */
    public function getReportSummary(int $organizationId): array
    {
        $pdo = Database::connection();
        $queries = [
            'tournaments' => 'SELECT COUNT(*) FROM tournaments WHERE organization_id = :org_id',
            'teams'       => 'SELECT COUNT(*) FROM teams WHERE organization_id = :org_id AND status <> \'archived\'',
            'players'     => 'SELECT COUNT(*) FROM players WHERE organization_id = :org_id AND status <> \'archived\'',
            'matches'     => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id',
            'completed'   => 'SELECT COUNT(*) FROM matches WHERE organization_id = :org_id AND status IN (\'completed\', \'tied\', \'no_result\')',
            'balls'       => 'SELECT COUNT(*) FROM ball_events WHERE organization_id = :org_id AND is_reversed = 0',
            'awards'      => 'SELECT COUNT(*) FROM tournament_awards WHERE organization_id = :org_id',
            'streams'     => 'SELECT COUNT(*) FROM streaming_links WHERE organization_id = :org_id AND is_active = 1',
            'audit_logs'  => 'SELECT COUNT(*) FROM audit_logs WHERE organization_id = :org_id',
        ];
        $out = [];
        foreach ($queries as $k => $sql) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':org_id' => $organizationId]);
            $out[$k] = (int) $stmt->fetchColumn();
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAuditLogs(int $organizationId, string $search = '', int $limit = 80): array
    {
        $safeLimit = max(1, min(200, $limit));
        $sql = 'SELECT a.action, a.entity_type, a.entity_id, a.ip_address, a.created_at,
                       u.full_name AS actor_name, u.email AS actor_email
                FROM audit_logs a
                LEFT JOIN users u ON u.id = a.user_id
                WHERE a.organization_id = :org_id';
        $params = [':org_id' => $organizationId];
        if (trim($search) !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)) . '%';
            $sql .= ' AND (a.action LIKE :q1 OR a.entity_type LIKE :q2 OR COALESCE(u.full_name, \'\') LIKE :q3)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
        }
        $sql .= " ORDER BY a.created_at DESC LIMIT {$safeLimit}";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function exportMatchesRows(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT t.name AS tournament_name, m.match_number, m.status,
                    ta.name AS team_a_name, tb.name AS team_b_name,
                    v.name AS venue_name, m.overs_per_innings, m.scheduled_at_utc, m.result_summary
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             WHERE m.organization_id = :org_id
             ORDER BY t.name ASC, COALESCE(m.match_number, 9999) ASC, m.id ASC
             LIMIT 2000"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function exportPlayersRows(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT full_name, display_name, jersey_number, player_role AS playing_role, batting_style, bowling_style, city, status
             FROM players
             WHERE organization_id = :org_id
             ORDER BY full_name ASC
             LIMIT 5000"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function exportPointsRows(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT t.name AS tournament_name, tm.name AS team_name, pt.played, pt.won, pt.lost, pt.tied,
                    pt.no_result, pt.points, pt.runs_scored, pt.legal_balls_faced, pt.runs_conceded,
                    pt.legal_balls_bowled, pt.nrr
             FROM points_table pt
             INNER JOIN tournaments t ON t.organization_id = pt.organization_id AND t.id = pt.tournament_id
             INNER JOIN teams tm ON tm.organization_id = pt.organization_id AND tm.id = pt.team_id
             WHERE pt.organization_id = :org_id
             ORDER BY t.name ASC, pt.points DESC, pt.nrr DESC
             LIMIT 2000"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
