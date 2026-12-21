<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Tournament Management Repository.
 *
 * Every query strictly filters by server-verified $organizationId to prevent
 * cross-tenant IDOR. Uses distinct PDO placeholders for native prepared statements.
 */
final class TournamentRepository
{
    /**
     * Paginated, searchable, filterable list of tournaments for an organization.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(
        int $organizationId,
        string $search = '',
        string $status = 'all',
        string $format = 'all',
        int $page = 1,
        int $perPage = 10
    ): array {
        $pdo = Database::connection();
        $where = ['t.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if ($status !== '' && $status !== 'all') {
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }

        if ($format !== '' && $format !== 'all') {
            $where[] = 't.format = :format';
            $params[':format'] = $format;
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(t.name LIKE :q1 OR COALESCE(t.short_name, \'\') LIKE :q2 OR COALESCE(t.season_label, \'\') LIKE :q3)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeLimit = max(1, min(50, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments t WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT t.id, t.uuid, t.organization_id, t.name, t.slug, t.short_name, t.season_label,
                       t.format, t.ball_type, t.overs_per_innings, t.balls_per_over, t.max_teams,
                       t.visibility, t.status, t.start_date, t.end_date, t.banner_media_id,
                       t.rules_json, t.created_at, t.updated_at,
                       mf.storage_path AS banner_path,
                       (SELECT COUNT(*) FROM tournament_teams tt WHERE tt.organization_id = t.organization_id AND tt.tournament_id = t.id) AS teams_count,
                       (SELECT COUNT(*) FROM tournament_groups tg WHERE tg.organization_id = t.organization_id AND tg.tournament_id = t.id) AS groups_count,
                       (SELECT COUNT(*) FROM tournament_stages ts WHERE ts.organization_id = t.organization_id AND ts.tournament_id = t.id) AS stages_count
                FROM tournaments t
                LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.banner_media_id
                WHERE {$whereSql}
                ORDER BY t.created_at DESC
                LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(int $organizationId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.uuid, t.organization_id, t.name, t.slug, t.short_name, t.season_label,
                    t.format, t.ball_type, t.overs_per_innings, t.balls_per_over, t.max_teams,
                    t.wide_runs, t.no_ball_runs, t.free_hit_on_no_ball, t.super_over_enabled,
                    t.points_win, t.points_tie, t.points_no_result, t.points_loss,
                    t.nrr_all_out_full_quota, t.rules_json, t.visibility, t.status,
                    t.start_date, t.end_date, t.banner_media_id, t.description,
                    t.created_by_user_id, t.created_at, t.updated_at,
                    mf.storage_path AS banner_path
             FROM tournaments t
             LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.banner_media_id
             WHERE t.organization_id = :org_id
               AND t.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $uuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $organizationId, int $tournamentId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.uuid, t.organization_id, t.name, t.slug, t.short_name, t.season_label,
                    t.format, t.ball_type, t.overs_per_innings, t.balls_per_over, t.max_teams,
                    t.wide_runs, t.no_ball_runs, t.free_hit_on_no_ball, t.super_over_enabled,
                    t.points_win, t.points_tie, t.points_no_result, t.points_loss,
                    t.nrr_all_out_full_quota, t.rules_json, t.visibility, t.status,
                    t.start_date, t.end_date, t.banner_media_id, t.description,
                    t.created_by_user_id, t.created_at, t.updated_at,
                    mf.storage_path AS banner_path
             FROM tournaments t
             LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.banner_media_id
             WHERE t.organization_id = :org_id
               AND t.id = :id
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':id'     => $tournamentId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function slugExists(int $organizationId, string $slug, ?int $excludeTournamentId = null): bool
    {
        $sql = 'SELECT 1 FROM tournaments WHERE organization_id = :org_id AND slug = :slug';
        $params = [
            ':org_id' => $organizationId,
            ':slug'   => $slug,
        ];
        if ($excludeTournamentId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeTournamentId;
        }
        $sql .= ' LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<int, array<string, mixed>> */
    public function listStages(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, stage_type, stage_order, advancing_teams_count, status, created_at
             FROM tournament_stages
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id
             ORDER BY stage_order ASC, id ASC'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findStageByUuid(int $organizationId, int $tournamentId, string $stageUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, stage_type, stage_order, advancing_teams_count, status
             FROM tournament_stages
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id
               AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
            ':uuid'     => $stageUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function nextStageOrder(int $organizationId, int $tournamentId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(stage_order), 0) + 1
             FROM tournament_stages
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
        ]);
        return max(1, (int) $stmt->fetchColumn());
    }

    /** @return array<int, array<string, mixed>> */
    public function listGroups(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tg.id, tg.uuid, tg.stage_id, tg.name, tg.sort_order,
                    ts.name AS stage_name, ts.uuid AS stage_uuid
             FROM tournament_groups tg
             LEFT JOIN tournament_stages ts ON ts.organization_id = tg.organization_id
                                            AND ts.tournament_id = tg.tournament_id
                                            AND ts.id = tg.stage_id
             WHERE tg.organization_id = :org_id
               AND tg.tournament_id = :tourn_id
             ORDER BY tg.sort_order ASC, tg.name ASC'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findGroupByUuid(int $organizationId, int $tournamentId, string $groupUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, stage_id, name, sort_order
             FROM tournament_groups
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id
               AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
            ':uuid'     => $groupUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listTournamentTeams(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tt.id, tt.uuid AS entry_uuid, tt.team_id, tt.group_id, tt.seed_number, tt.status,
                    tm.uuid AS team_uuid, tm.name AS team_name, tm.short_name, tm.city,
                    tg.uuid AS group_uuid, tg.name AS group_name
             FROM tournament_teams tt
             INNER JOIN teams tm ON tm.organization_id = tt.organization_id AND tm.id = tt.team_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = tt.organization_id
                                            AND tg.tournament_id = tt.tournament_id
                                            AND tg.id = tt.group_id
             WHERE tt.organization_id = :org_id
               AND tt.tournament_id = :tourn_id
             ORDER BY COALESCE(tg.sort_order, 999) ASC, COALESCE(tt.seed_number, 999) ASC, tm.name ASC'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listOrgTeams(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, short_name, city, status
             FROM teams
             WHERE organization_id = :org_id
               AND status <> \'archived\'
             ORDER BY name ASC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findTeamByUuid(int $organizationId, string $teamUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, short_name, status
             FROM teams
             WHERE organization_id = :org_id
               AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $teamUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function countTournamentTeams(int $organizationId, int $tournamentId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*)
             FROM tournament_teams
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function countMatchesForStage(int $organizationId, int $tournamentId, int $stageId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*)
             FROM matches
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id
               AND stage_id = :stage_id'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
            ':stage_id' => $stageId,
        ]);
        return (int) $stmt->fetchColumn();
    }
}
