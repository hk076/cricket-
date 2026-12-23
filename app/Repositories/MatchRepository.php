<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Match & Fixture Data Access Layer.
 *
 * Every query strictly filters by server-verified $organizationId and uses
 * distinct named PDO placeholders for ATTR_EMULATE_PREPARES => false.
 */
final class MatchRepository
{
    /**
     * Paginated, filterable match & fixture directory.
     *
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(int $organizationId, array $filters = [], int $page = 1, int $perPage = 15): array
    {
        $pdo = Database::connection();
        $where = ['m.organization_id = :org_id'];
        $params = [':org_id' => $organizationId];

        if (!empty($filters['tournament_id'])) {
            $where[] = 'm.tournament_id = :tourn_id';
            $params[':tourn_id'] = (int) $filters['tournament_id'];
        }
        if (!empty($filters['stage_id'])) {
            $where[] = 'm.stage_id = :stage_id';
            $params[':stage_id'] = (int) $filters['stage_id'];
        }
        if (!empty($filters['group_id'])) {
            $where[] = 'm.group_id = :group_id';
            $params[':group_id'] = (int) $filters['group_id'];
        }
        if (!empty($filters['venue_id'])) {
            $where[] = 'm.venue_id = :venue_id';
            $params[':venue_id'] = (int) $filters['venue_id'];
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = 'm.status = :status';
            $params[':status'] = (string) $filters['status'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'm.scheduled_at_utc >= :date_from';
            $params[':date_from'] = local_to_utc((string) $filters['date_from'], '00:00') ?? (string) $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'm.scheduled_at_utc <= :date_to';
            $toUtc = local_to_utc((string) $filters['date_to'], '23:59');
            $params[':date_to'] = $toUtc !== null ? substr($toUtc, 0, 17) . '59' : (string) $filters['date_to'] . ' 23:59:59';
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(t.name LIKE :q1 OR ta.name LIKE :q2 OR tb.name LIKE :q3 OR COALESCE(m.title, \'\') LIKE :q4 OR COALESCE(v.name, \'\') LIKE :q5)';
            $params[':q1'] = $escaped;
            $params[':q2'] = $escaped;
            $params[':q3'] = $escaped;
            $params[':q4'] = $escaped;
            $params[':q5'] = $escaped;
        }

        $whereSql = implode(' AND ', $where);
        $safeLimit = max(1, min(100, $perPage));
        $safeOffset = max(0, ($page - 1) * $safeLimit);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT m.id, m.uuid, m.tournament_id, m.stage_id, m.group_id, m.venue_id,
                       m.match_number, m.fixture_round, m.title, m.fixture_key,
                       m.team_a_id, m.team_b_id, m.scheduled_at_utc,
                       m.overs_per_innings, m.balls_per_over, m.max_legal_balls_per_innings,
                       m.toss_winner_team_id, m.toss_decision, m.status, m.status_notes,
                       m.winner_team_id, m.result_summary, m.visibility,
                       t.uuid AS tournament_uuid, t.name AS tournament_name, t.short_name AS tournament_short,
                       ts.uuid AS stage_uuid, ts.name AS stage_name, ts.stage_type,
                       tg.uuid AS group_uuid, tg.name AS group_name,
                       v.uuid AS venue_uuid, v.name AS venue_name, v.city AS venue_city,
                       ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                       tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                       (SELECT mo.official_name FROM match_officials mo WHERE mo.organization_id = m.organization_id AND mo.match_id = m.id AND mo.official_role = 'primary_scorer' ORDER BY mo.id ASC LIMIT 1) AS scorer_name
                FROM matches m
                INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
                LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
                LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
                LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
                INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
                INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
                WHERE {$whereSql}
                ORDER BY (m.scheduled_at_utc IS NULL) ASC, m.scheduled_at_utc ASC, COALESCE(m.fixture_round, 999) ASC, COALESCE(m.match_number, 99999) ASC, m.id ASC
                LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
        ];
    }

    /**
     * Fetch all scheduled matches for a given UTC calendar month (YYYY-MM).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByMonth(int $organizationId, string $monthStartUtc, string $monthEndUtc, ?int $tournamentId = null): array
    {
        $where = [
            'm.organization_id = :org_id',
            'm.scheduled_at_utc IS NOT NULL',
            'm.scheduled_at_utc >= :start_utc',
            'm.scheduled_at_utc <= :end_utc',
        ];
        $params = [
            ':org_id'    => $organizationId,
            ':start_utc' => $monthStartUtc,
            ':end_utc'   => $monthEndUtc,
        ];
        if ($tournamentId !== null) {
            $where[] = 'm.tournament_id = :tourn_id';
            $params[':tourn_id'] = $tournamentId;
        }

        $sql = 'SELECT m.uuid, m.title, m.match_number, m.fixture_round, m.scheduled_at_utc,
                       m.status, m.overs_per_innings,
                       t.name AS tournament_name, t.uuid AS tournament_uuid,
                       ta.name AS team_a_name, ta.short_name AS team_a_short,
                       tb.name AS team_b_name, tb.short_name AS team_b_short,
                       v.name AS venue_name
                FROM matches m
                INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
                INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
                INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
                LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY m.scheduled_at_utc ASC, m.id ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(int $organizationId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.organization_id, m.tournament_id, m.stage_id, m.group_id, m.venue_id,
                    m.match_number, m.fixture_round, m.title, m.fixture_key,
                    m.team_a_id, m.team_b_id, m.scheduled_at_utc,
                    m.overs_per_innings, m.balls_per_over, m.max_legal_balls_per_innings,
                    m.toss_winner_team_id, m.toss_decision, m.status, m.status_notes,
                    m.winner_team_id, m.win_margin_runs, m.win_margin_wickets, m.result_summary,
                    m.visibility, m.started_at_utc, m.completed_at_utc, m.created_by_user_id,
                    m.created_at, m.updated_at,
                    t.uuid AS tournament_uuid, t.name AS tournament_name, t.status AS tournament_status, t.format AS tournament_format,
                    ts.uuid AS stage_uuid, ts.name AS stage_name,
                    tg.uuid AS group_uuid, tg.name AS group_name,
                    v.uuid AS venue_uuid, v.name AS venue_name, v.city AS venue_city, v.pitch_type,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                    tw.uuid AS toss_winner_uuid, tw.name AS toss_winner_name, tw.short_name AS toss_winner_short
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN teams tw ON tw.organization_id = m.organization_id AND tw.id = m.toss_winner_team_id
             WHERE m.organization_id = :org_id
               AND m.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listOfficials(int $organizationId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mo.id, mo.uuid, mo.user_id, mo.official_role, mo.official_name, mo.phone,
                    u.uuid AS user_uuid, u.email AS user_email
             FROM match_officials mo
             LEFT JOIN users u ON u.id = mo.user_id
             WHERE mo.organization_id = :org_id
               AND mo.match_id = :match_id
             ORDER BY FIELD(mo.official_role,
                \'match_manager\', \'primary_scorer\', \'assistant_scorer\',
                \'on_field_umpire_1\', \'on_field_umpire_2\', \'third_umpire\',
                \'match_referee\', \'commentator\'), mo.id ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findOfficialByUuid(int $organizationId, int $matchId, string $officialUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, user_id, official_role, official_name
             FROM match_officials
             WHERE organization_id = :org_id
               AND match_id = :match_id
               AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':match_id' => $matchId,
            ':uuid'     => $officialUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchPlayers(int $organizationId, int $matchId, ?int $teamId = null): array
    {
        $where = ['mp.organization_id = :org_id', 'mp.match_id = :match_id'];
        $params = [':org_id' => $organizationId, ':match_id' => $matchId];
        if ($teamId !== null) {
            $where[] = 'mp.team_id = :team_id';
            $params[':team_id'] = $teamId;
        }

        $sql = 'SELECT mp.id, mp.uuid, mp.team_id, mp.player_id, mp.batting_order,
                       mp.is_playing_xi, mp.is_captain, mp.is_vice_captain,
                       mp.is_wicket_keeper, mp.is_substitute,
                       p.uuid AS player_uuid, p.full_name, p.player_role, p.batting_style, p.bowling_style
                FROM match_players mp
                INNER JOIN players p ON p.organization_id = mp.organization_id AND p.id = mp.player_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY mp.is_playing_xi DESC, mp.is_substitute ASC, COALESCE(mp.batting_order, 99) ASC, p.full_name ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Fetch candidate players for Playing XI selection for a match team.
     * Prefers active tournament squad, falls back to active club squad.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listEligibleSquadForMatch(int $organizationId, int $tournamentId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS player_id, p.uuid AS player_uuid, p.full_name, p.player_role,
                    p.batting_style, p.bowling_style, tp.is_captain, tp.is_vice_captain,
                    tp.is_wicket_keeper, tp.jersey_number
             FROM team_players tp
             INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id
             WHERE tp.organization_id = :org_id
               AND tp.team_id = :team_id
               AND tp.tournament_id = :tourn_id
               AND tp.status = \'active\'
               AND p.status <> \'archived\'
             ORDER BY tp.is_captain DESC, tp.is_vice_captain DESC, p.full_name ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':team_id' => $teamId, ':tourn_id' => $tournamentId]);
        $tournSquad = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($tournSquad !== []) {
            return $tournSquad;
        }

        $clubStmt = Database::connection()->prepare(
            'SELECT p.id AS player_id, p.uuid AS player_uuid, p.full_name, p.player_role,
                    p.batting_style, p.bowling_style, tp.is_captain, tp.is_vice_captain,
                    tp.is_wicket_keeper, tp.jersey_number
             FROM team_players tp
             INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id
             WHERE tp.organization_id = :org_id
               AND tp.team_id = :team_id
               AND tp.tournament_id IS NULL
               AND tp.status = \'active\'
               AND p.status <> \'archived\'
             ORDER BY tp.is_captain DESC, tp.is_vice_captain DESC, p.full_name ASC'
        );
        $clubStmt->execute([':org_id' => $organizationId, ':team_id' => $teamId]);
        return $clubStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listOrgMembersForOfficials(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id AS user_id, u.uuid AS user_uuid, u.full_name, u.email, u.phone,
                    r.slug AS role_slug, r.name AS role_name
             FROM organization_members om
             INNER JOIN users u ON u.id = om.user_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
               AND om.status = \'active\'
               AND u.status = \'active\'
             ORDER BY u.full_name ASC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findActiveOrgMemberByUserUuid(int $organizationId, string $userUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id AS user_id, u.uuid AS user_uuid, u.full_name, u.email, u.phone, r.slug AS role_slug
             FROM organization_members om
             INNER JOIN users u ON u.id = om.user_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :org_id
               AND u.uuid = :user_uuid
               AND om.status = \'active\'
               AND u.status = \'active\'
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':user_uuid' => $userUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listInningsForMatch(int $organizationId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.id, mi.uuid, mi.innings_number, mi.is_super_over,
                    mi.batting_team_id, mi.bowling_team_id, mi.max_legal_balls, mi.status,
                    bt.name AS batting_team_name, bt.short_name AS batting_team_short,
                    bw.name AS bowling_team_name, bw.short_name AS bowling_team_short
             FROM match_innings mi
             INNER JOIN teams bt ON bt.organization_id = mi.organization_id AND bt.id = mi.batting_team_id
             INNER JOIN teams bw ON bw.organization_id = mi.organization_id AND bw.id = mi.bowling_team_id
             WHERE mi.organization_id = :org_id
               AND mi.match_id = :match_id
             ORDER BY mi.innings_number ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function hasBallEvents(int $organizationId, int $matchId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM ball_events WHERE organization_id = :org_id AND match_id = :match_id LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId]);
        return $stmt->fetchColumn() !== false;
    }

    public function nextMatchNumber(int $organizationId, int $tournamentId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(match_number), 0) + 1
             FROM matches
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return max(1, (int) $stmt->fetchColumn());
    }

    /**
     * Fetch approved/registered teams eligible for fixture generation.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listFixtureCandidates(int $organizationId, int $tournamentId, ?int $groupId = null): array
    {
        $where = [
            'tt.organization_id = :org_id',
            'tt.tournament_id = :tourn_id',
            'tt.status IN (\'registered\', \'approved\')',
        ];
        $params = [':org_id' => $organizationId, ':tourn_id' => $tournamentId];

        if ($groupId !== null) {
            $where[] = 'tt.group_id = :group_id';
            $params[':group_id'] = $groupId;
        }

        $sql = 'SELECT tt.team_id, tt.group_id, tt.seed_number, tt.status,
                       tm.uuid AS team_uuid, tm.name AS team_name, tm.short_name
                FROM tournament_teams tt
                INNER JOIN teams tm ON tm.organization_id = tt.organization_id AND tm.id = tt.team_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY COALESCE(tt.seed_number, 9999) ASC, tm.name ASC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Fetch existing fixture keys and team-pair signatures for duplicate prevention.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listExistingMatchesForDedup(int $organizationId, int $tournamentId, ?int $stageId = null, ?int $groupId = null): array
    {
        $where = ['organization_id = :org_id', 'tournament_id = :tourn_id'];
        $params = [':org_id' => $organizationId, ':tourn_id' => $tournamentId];

        if ($stageId !== null) {
            $where[] = 'stage_id = :stage_id';
            $params[':stage_id'] = $stageId;
        }
        if ($groupId !== null) {
            $where[] = 'group_id = :group_id';
            $params[':group_id'] = $groupId;
        }

        $sql = 'SELECT id, uuid, stage_id, group_id, team_a_id, team_b_id, fixture_key, status
                FROM matches
                WHERE ' . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function isTeamRegisteredInTournament(int $organizationId, int $tournamentId, int $teamId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1
             FROM tournament_teams
             WHERE organization_id = :org_id
               AND tournament_id = :tourn_id
               AND team_id = :team_id
               AND status IN (\'registered\', \'approved\')
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournamentId,
            ':team_id'  => $teamId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Fetch all active tournaments with nested stages, groups, and registered teams
     * for safe cascading dropdowns on Match Create/Edit forms.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTournamentFormMeta(int $organizationId): array
    {
        $pdo = Database::connection();
        $tStmt = $pdo->prepare(
            'SELECT id, uuid, name, format, overs_per_innings, balls_per_over, status
             FROM tournaments
             WHERE organization_id = :org_id
               AND status <> \'archived\'
             ORDER BY created_at DESC'
        );
        $tStmt->execute([':org_id' => $organizationId]);
        $tournaments = $tStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $meta = [];
        $stageStmt = $pdo->prepare(
            'SELECT uuid, name, stage_type, stage_order
             FROM tournament_stages
             WHERE organization_id = :org_id AND tournament_id = :tourn_id
             ORDER BY stage_order ASC, id ASC'
        );
        $groupStmt = $pdo->prepare(
            'SELECT uuid, name, sort_order
             FROM tournament_groups
             WHERE organization_id = :org_id AND tournament_id = :tourn_id
             ORDER BY sort_order ASC, name ASC'
        );
        $teamStmt = $pdo->prepare(
            'SELECT tm.uuid, tm.name, tm.short_name, tg.uuid AS group_uuid
             FROM tournament_teams tt
             INNER JOIN teams tm ON tm.organization_id = tt.organization_id AND tm.id = tt.team_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = tt.organization_id
                                            AND tg.tournament_id = tt.tournament_id
                                            AND tg.id = tt.group_id
             WHERE tt.organization_id = :org_id
               AND tt.tournament_id = :tourn_id
               AND tt.status IN (\'registered\', \'approved\')
             ORDER BY tm.name ASC'
        );

        foreach ($tournaments as $t) {
            $tid = (int) $t['id'];
            $stageStmt->execute([':org_id' => $organizationId, ':tourn_id' => $tid]);
            $groupStmt->execute([':org_id' => $organizationId, ':tourn_id' => $tid]);
            $teamStmt->execute([':org_id' => $organizationId, ':tourn_id' => $tid]);

            $meta[] = [
                'uuid'              => (string) $t['uuid'],
                'name'              => (string) $t['name'],
                'format'            => (string) $t['format'],
                'overs_per_innings' => (int) $t['overs_per_innings'],
                'balls_per_over'    => (int) $t['balls_per_over'],
                'status'            => (string) $t['status'],
                'stages'            => $stageStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
                'groups'            => $groupStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
                'teams'             => $teamStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            ];
        }

        return $meta;
    }
}
