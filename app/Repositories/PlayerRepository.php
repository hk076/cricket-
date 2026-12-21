<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Player Registry & Career Statistics Repository.
 * Every query strictly enforces verified $organizationId.
 */
final class PlayerRepository
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(
        int $organizationId,
        string $search = '',
        string $role = 'all',
        string $status = 'all',
        int $page = 1,
        int $perPage = 15
    ): array {
        $pdo = Database::connection();
        $where = ['p.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if ($role !== '' && $role !== 'all') {
            $where[] = 'p.player_role = :role';
            $params[':role'] = $role;
        }
        if ($status !== '' && $status !== 'all') {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(p.full_name LIKE :q1 OR COALESCE(p.city, \'\') LIKE :q2 OR COALESCE(p.phone, \'\') LIKE :q3 OR COALESCE(p.bowling_style, \'\') LIKE :q4)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
            $params[':q4'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeLimit = max(1, min(50, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM players p WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.id, p.uuid, p.full_name, p.display_name, p.jersey_number,
                       p.batting_style, p.bowling_style, p.player_role,
                       p.phone, p.city, p.email, p.status, p.photo_media_id,
                       p.created_at, p.updated_at,
                       mf.storage_path AS photo_path,
                       (SELECT COUNT(DISTINCT tp.team_id) FROM team_players tp WHERE tp.organization_id = p.organization_id AND tp.player_id = p.id) AS teams_count
                FROM players p
                LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
                WHERE {$whereSql}
                ORDER BY p.full_name ASC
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
            'SELECT p.id, p.uuid, p.organization_id, p.full_name, p.display_name, p.date_of_birth,
                    p.jersey_number, p.batting_style, p.bowling_style, p.player_role,
                    p.phone, p.city, p.email, p.photo_media_id, p.status, p.created_at, p.updated_at,
                    mf.storage_path AS photo_path
             FROM players p
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             WHERE p.organization_id = :org_id AND p.uuid = :uuid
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
            'SELECT p.id, p.uuid, p.organization_id, p.full_name, p.display_name, p.date_of_birth,
                    p.jersey_number, p.batting_style, p.bowling_style, p.player_role,
                    p.phone, p.city, p.email, p.photo_media_id, p.status, p.created_at, p.updated_at,
                    mf.storage_path AS photo_path
             FROM players p
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             WHERE p.organization_id = :org_id AND p.id = :id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Find an existing player identity inside the same organization to prevent duplicates.
     * Matches by phone (when provided) OR case-insensitive (full_name + city).
     *
     * @return array<string, mixed>|null
     */
    public function findDuplicate(int $organizationId, string $fullName, ?string $phone, ?string $city, ?int $excludePlayerId = null): ?array
    {
        $pdo = Database::connection();

        if ($phone !== null && $phone !== '') {
            $sql = 'SELECT id, uuid, full_name, phone, city FROM players WHERE organization_id = :org_id AND phone = :phone';
            $params = [':org_id' => $organizationId, ':phone' => $phone];
            if ($excludePlayerId !== null) {
                $sql .= ' AND id <> :exclude_id';
                $params[':exclude_id'] = $excludePlayerId;
            }
            $stmt = $pdo->prepare($sql . ' LIMIT 1');
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return $row;
            }
        }

        $sql = 'SELECT id, uuid, full_name, phone, city
                FROM players
                WHERE organization_id = :org_id
                  AND LOWER(full_name) = LOWER(:name)
                  AND LOWER(COALESCE(city, \'\')) = LOWER(:city)';
        $params = [
            ':org_id' => $organizationId,
            ':name'   => $fullName,
            ':city'   => $city ?? '',
        ];
        if ($excludePlayerId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludePlayerId;
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAllActive(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, full_name, player_role, city, phone
             FROM players
             WHERE organization_id = :org_id AND status = \'active\'
             ORDER BY full_name ASC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Full historical & active team memberships across club rosters and tournaments.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMembershipHistory(int $organizationId, int $playerId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tp.uuid AS membership_uuid, tp.status, tp.is_captain, tp.is_vice_captain,
                    tp.is_wicket_keeper, tp.jersey_number, tp.created_at, tp.updated_at,
                    tm.uuid AS team_uuid, tm.name AS team_name, tm.short_name,
                    t.uuid AS tournament_uuid, t.name AS tournament_name, t.season_label
             FROM team_players tp
             INNER JOIN teams tm ON tm.organization_id = tp.organization_id AND tm.id = tp.team_id
             LEFT JOIN tournaments t ON t.organization_id = tp.organization_id AND t.id = tp.tournament_id
             WHERE tp.organization_id = :org_id AND tp.player_id = :player_id
             ORDER BY tp.created_at DESC'
        );
        $stmt->execute([':org_id' => $organizationId, ':player_id' => $playerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Aggregated player statistics from player_match_statistics (always real DB data).
     *
     * @return array<string, int|float|string>
     */
    public function getCareerStats(int $organizationId, int $playerId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT match_id) AS matches,
                    COUNT(DISTINCT innings_id) AS innings,
                    COALESCE(SUM(runs_scored), 0) AS runs,
                    COALESCE(SUM(balls_faced), 0) AS balls_faced,
                    COALESCE(SUM(fours_hit), 0) AS fours,
                    COALESCE(SUM(sixes_hit), 0) AS sixes,
                    COALESCE(SUM(is_out), 0) AS dismissals,
                    COALESCE(MAX(runs_scored), 0) AS highest_score,
                    COALESCE(SUM(legal_balls_bowled), 0) AS legal_balls_bowled,
                    COALESCE(SUM(runs_conceded), 0) AS runs_conceded,
                    COALESCE(SUM(wickets_credited), 0) AS wickets,
                    COALESCE(SUM(maidens_bowled), 0) AS maidens,
                    COALESCE(SUM(catches_taken), 0) AS catches,
                    COALESCE(SUM(stumpings_made), 0) AS stumpings,
                    COALESCE(SUM(run_outs_direct + run_outs_assisted), 0) AS run_outs
             FROM player_match_statistics
             WHERE organization_id = :org_id AND player_id = :player_id'
        );
        $stmt->execute([':org_id' => $organizationId, ':player_id' => $playerId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $runs = (int) ($r['runs'] ?? 0);
        $balls = (int) ($r['balls_faced'] ?? 0);
        $dismissals = (int) ($r['dismissals'] ?? 0);
        $bowledBalls = (int) ($r['legal_balls_bowled'] ?? 0);
        $runsConceded = (int) ($r['runs_conceded'] ?? 0);

        return [
            'matches'            => (int) ($r['matches'] ?? 0),
            'innings'            => (int) ($r['innings'] ?? 0),
            'runs'               => $runs,
            'balls_faced'        => $balls,
            'fours'              => (int) ($r['fours'] ?? 0),
            'sixes'              => (int) ($r['sixes'] ?? 0),
            'highest_score'      => (int) ($r['highest_score'] ?? 0),
            'batting_average'    => $dismissals > 0 ? round($runs / $dismissals, 2) : (float) $runs,
            'strike_rate'        => $balls > 0 ? round(($runs / $balls) * 100, 2) : 0.0,
            'legal_balls_bowled' => $bowledBalls,
            'overs_bowled_text'  => sprintf('%d.%d', intdiv($bowledBalls, 6), $bowledBalls % 6),
            'runs_conceded'      => $runsConceded,
            'wickets'            => (int) ($r['wickets'] ?? 0),
            'maidens'            => (int) ($r['maidens'] ?? 0),
            'economy_rate'       => $bowledBalls > 0 ? round(($runsConceded / ($bowledBalls / 6)), 2) : 0.0,
            'catches'            => (int) ($r['catches'] ?? 0),
            'stumpings'          => (int) ($r['stumpings'] ?? 0),
            'run_outs'           => (int) ($r['run_outs'] ?? 0),
        ];
    }
}
