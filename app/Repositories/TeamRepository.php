<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Team Management Repository.
 * Every query strictly filters by verified $organizationId and uses distinct PDO placeholders.
 */
final class TeamRepository
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(int $organizationId, string $search = '', string $status = 'all', int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        $where = ['tm.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if ($status !== '' && $status !== 'all') {
            $where[] = 'tm.status = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(tm.name LIKE :q1 OR tm.short_name LIKE :q2 OR COALESCE(tm.city, \'\') LIKE :q3 OR COALESCE(tm.manager_name, \'\') LIKE :q4)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
            $params[':q4'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeLimit = max(1, min(50, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM teams tm WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT tm.id, tm.uuid, tm.name, tm.short_name, tm.city, tm.primary_color,
                       tm.manager_name, tm.manager_phone, tm.status, tm.logo_media_id,
                       tm.created_at, tm.updated_at,
                       mf.storage_path AS logo_path,
                       (SELECT COUNT(*) FROM team_players tp WHERE tp.organization_id = tm.organization_id AND tp.team_id = tm.id AND tp.tournament_id IS NULL AND tp.status = 'active') AS squad_count,
                       (SELECT COUNT(*) FROM tournament_teams tt WHERE tt.organization_id = tm.organization_id AND tt.team_id = tm.id) AS tournaments_count,
                       (SELECT p.full_name FROM team_players tp INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id WHERE tp.organization_id = tm.organization_id AND tp.team_id = tm.id AND tp.tournament_id IS NULL AND tp.is_captain = 1 AND tp.status = 'active' LIMIT 1) AS captain_name,
                       (SELECT p.full_name FROM team_players tp INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id WHERE tp.organization_id = tm.organization_id AND tp.team_id = tm.id AND tp.tournament_id IS NULL AND tp.is_vice_captain = 1 AND tp.status = 'active' LIMIT 1) AS vice_captain_name
                FROM teams tm
                LEFT JOIN media_files mf ON mf.organization_id = tm.organization_id AND mf.id = tm.logo_media_id
                WHERE {$whereSql}
                ORDER BY tm.name ASC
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
            'SELECT tm.id, tm.uuid, tm.organization_id, tm.name, tm.short_name, tm.city,
                    tm.primary_color, tm.logo_media_id, tm.manager_name, tm.manager_phone,
                    tm.status, tm.created_at, tm.updated_at,
                    mf.storage_path AS logo_path
             FROM teams tm
             LEFT JOIN media_files mf ON mf.organization_id = tm.organization_id AND mf.id = tm.logo_media_id
             WHERE tm.organization_id = :org_id AND tm.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $organizationId, int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tm.id, tm.uuid, tm.organization_id, tm.name, tm.short_name, tm.city,
                    tm.primary_color, tm.logo_media_id, tm.manager_name, tm.manager_phone,
                    tm.status, tm.created_at, tm.updated_at,
                    mf.storage_path AS logo_path
             FROM teams tm
             LEFT JOIN media_files mf ON mf.organization_id = tm.organization_id AND mf.id = tm.logo_media_id
             WHERE tm.organization_id = :org_id AND tm.id = :id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function nameExists(int $organizationId, string $name, ?int $excludeTeamId = null): bool
    {
        $sql = 'SELECT 1 FROM teams WHERE organization_id = :org_id AND LOWER(name) = LOWER(:name)';
        $params = [':org_id' => $organizationId, ':name' => $name];
        if ($excludeTeamId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeTeamId;
        }
        $stmt = Database::connection()->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * List club squad or tournament-scoped squad (includes historical released members when $includeHistorical = true).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSquad(int $organizationId, int $teamId, ?int $tournamentId = null, bool $includeHistorical = false): array
    {
        $where = ['tp.organization_id = :org_id', 'tp.team_id = :team_id'];
        $params = [':org_id' => $organizationId, ':team_id' => $teamId];

        if ($tournamentId === null) {
            $where[] = 'tp.tournament_id IS NULL';
        } else {
            $where[] = 'tp.tournament_id = :tourn_id';
            $params[':tourn_id'] = $tournamentId;
        }
        if (!$includeHistorical) {
            $where[] = 'tp.status = \'active\'';
        }

        $stmt = Database::connection()->prepare(
            'SELECT tp.id AS membership_id, tp.uuid AS membership_uuid, tp.tournament_id,
                    tp.is_captain, tp.is_vice_captain, tp.is_wicket_keeper,
                    tp.jersey_number, tp.status AS membership_status, tp.created_at AS joined_at,
                    p.id AS player_id, p.uuid AS player_uuid, p.full_name, p.display_name,
                    p.batting_style, p.bowling_style, p.player_role, p.phone, p.city,
                    mf.storage_path AS photo_path
             FROM team_players tp
             INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY tp.status ASC, tp.is_captain DESC, tp.is_vice_captain DESC, p.full_name ASC'
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listRegisteredTournaments(int $organizationId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tt.uuid AS entry_uuid, tt.status AS reg_status, tt.seed_number, tt.created_at AS registered_at,
                    t.id AS tournament_id, t.uuid AS tournament_uuid, t.name AS tournament_name,
                    t.format, t.status AS tournament_status, t.start_date, t.end_date,
                    tg.name AS group_name
             FROM tournament_teams tt
             INNER JOIN tournaments t ON t.organization_id = tt.organization_id AND t.id = tt.tournament_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = tt.organization_id
                                            AND tg.tournament_id = tt.tournament_id
                                            AND tg.id = tt.group_id
             WHERE tt.organization_id = :org_id AND tt.team_id = :team_id
             ORDER BY tt.created_at DESC'
        );
        $stmt->execute([':org_id' => $organizationId, ':team_id' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listAvailableTournaments(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, format, status, max_teams
             FROM tournaments
             WHERE organization_id = :org_id
               AND status IN (\'draft\', \'registration\', \'live\')
             ORDER BY created_at DESC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function hasDependencies(int $organizationId, int $teamId): bool
    {
        $pdo = Database::connection();
        $checks = [
            'SELECT 1 FROM team_players WHERE organization_id = :org_id AND team_id = :tid LIMIT 1',
            'SELECT 1 FROM tournament_teams WHERE organization_id = :org_id AND team_id = :tid LIMIT 1',
            'SELECT 1 FROM matches WHERE organization_id = :org_id AND (team_a_id = :tid1 OR team_b_id = :tid2) LIMIT 1',
        ];
        foreach ($checks as $i => $sql) {
            $stmt = $pdo->prepare($sql);
            if ($i === 2) {
                $stmt->execute([':org_id' => $organizationId, ':tid1' => $teamId, ':tid2' => $teamId]);
            } else {
                $stmt->execute([':org_id' => $organizationId, ':tid' => $teamId]);
            }
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    }
}
