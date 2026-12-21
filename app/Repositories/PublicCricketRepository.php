<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Strictly Read-Only Public Cricket Repository.
 *
 * Security Invariants:
 * - Only active organizations (`organizations.status = 'active'`) are exposed.
 * - Only public tournaments (`tournaments.visibility = 'public' AND status IN ('registration','live','completed')`).
 * - Only public matches (`matches.visibility = 'public'`) inside public tournaments.
 * - ZERO PII columns are ever selected (no emails, phones, manager_phone, password hashes, tokens, settings_json).
 * - Uses distinct PDO named placeholders for every parameter binding.
 */
final class PublicCricketRepository
{
    /** @return array<string, int> */
    public function getPublicSummaryCounts(): array
    {
        $pdo = Database::connection();

        $tCount = (int) ($pdo->query(
            "SELECT COUNT(*) FROM tournaments t
             INNER JOIN organizations o ON o.id = t.organization_id
             WHERE o.status = 'active'
               AND t.visibility = 'public'
               AND t.status IN ('registration', 'live', 'completed')"
        )->fetchColumn() ?: 0);

        $liveCount = (int) ($pdo->query(
            "SELECT COUNT(*) FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN organizations o ON o.id = m.organization_id
             WHERE o.status = 'active'
               AND t.visibility = 'public'
               AND t.status IN ('registration', 'live', 'completed')
               AND m.visibility = 'public'
               AND m.status IN ('live', 'innings_break', 'super_over', 'toss')"
        )->fetchColumn() ?: 0);

        $upcomingCount = (int) ($pdo->query(
            "SELECT COUNT(*) FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN organizations o ON o.id = m.organization_id
             WHERE o.status = 'active'
               AND t.visibility = 'public'
               AND t.status IN ('registration', 'live', 'completed')
               AND m.visibility = 'public'
               AND m.status IN ('scheduled', 'postponed')"
        )->fetchColumn() ?: 0);

        $completedCount = (int) ($pdo->query(
            "SELECT COUNT(*) FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN organizations o ON o.id = m.organization_id
             WHERE o.status = 'active'
               AND t.visibility = 'public'
               AND t.status IN ('registration', 'live', 'completed')
               AND m.visibility = 'public'
               AND m.status IN ('completed', 'tied', 'no_result', 'abandoned')"
        )->fetchColumn() ?: 0);

        return [
            'tournaments' => $tCount,
            'live'        => $liveCount,
            'upcoming'    => $upcomingCount,
            'completed'   => $completedCount,
        ];
    }

    /**
     * @param array<int, string> $statuses
     * @return array<int, array<string, mixed>>
     */
    public function listPublicMatchesByStatuses(array $statuses, string $orderSql, int $limit = 30, int $offset = 0, string $search = ''): array
    {
        if ($statuses === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($statuses) as $idx => $st) {
            $ph = ':st_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $st;
        }

        $sql = 'SELECT m.id, m.uuid, m.match_number, m.title, m.scheduled_at_utc,
                       m.overs_per_innings, m.balls_per_over, m.max_legal_balls_per_innings,
                       m.status, m.result_summary, m.team_a_id, m.team_b_id,
                       m.toss_winner_team_id, m.toss_decision, m.winner_team_id,
                       t.uuid AS tournament_uuid, t.name AS tournament_name, t.short_name AS tournament_short,
                       o.name AS organization_name,
                       ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                       mfa.storage_path AS team_a_logo,
                       tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                       mfb.storage_path AS team_b_logo,
                       v.name AS venue_name, v.city AS venue_city,
                       ts.name AS stage_name, tg.name AS group_name
                FROM matches m
                INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
                INNER JOIN organizations o ON o.id = m.organization_id
                INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
                INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
                LEFT JOIN media_files mfa ON mfa.organization_id = ta.organization_id AND mfa.id = ta.logo_media_id
                LEFT JOIN media_files mfb ON mfb.organization_id = tb.organization_id AND mfb.id = tb.logo_media_id
                LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
                LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
                LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
                WHERE o.status = \'active\'
                  AND t.visibility = \'public\'
                  AND t.status IN (\'registration\', \'live\', \'completed\')
                  AND m.visibility = \'public\'
                  AND m.status IN (' . implode(', ', $placeholders) . ')';

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (t.name LIKE :srch_t OR ta.name LIKE :srch_a OR tb.name LIKE :srch_b OR v.name LIKE :srch_v)';
            $params[':srch_t'] = $like;
            $params[':srch_a'] = $like;
            $params[':srch_b'] = $like;
            $params[':srch_v'] = $like;
        }

        $safeLimit = max(1, min(100, $limit));
        $safeOffset = max(0, $offset);
        $sql .= ' ORDER BY ' . $orderSql . ' LIMIT ' . $safeLimit . ' OFFSET ' . $safeOffset;

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Fetch compact innings scores for a list of public match IDs.
     *
     * @param array<int, int> $matchIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function listInningsSummariesForMatchIds(array $matchIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $matchIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $idx => $id) {
            $ph = ':mid_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }

        $stmt = Database::connection()->prepare(
            'SELECT mi.match_id, mi.innings_number, mi.is_super_over, mi.batting_team_id,
                    mi.target_runs, mi.max_legal_balls, mi.status,
                    COALESCE(st.total_runs, 0) AS total_runs,
                    COALESCE(st.wickets_lost, 0) AS wickets_lost,
                    COALESCE(st.legal_balls, 0) AS legal_balls
             FROM match_innings mi
             LEFT JOIN innings_state st ON st.organization_id = mi.organization_id AND st.innings_id = mi.id
             WHERE mi.match_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY mi.match_id ASC, mi.innings_number ASC'
        );
        $stmt->execute($params);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $grouped[(int) $row['match_id']][] = $row;
        }
        return $grouped;
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTournaments(string $search = '', string $statusFilter = '', int $limit = 30, int $offset = 0): array
    {
        $sql = 'SELECT t.id, t.uuid, t.name, t.short_name, t.season_label, t.format, t.ball_type,
                       t.overs_per_innings, t.balls_per_over, t.status, t.start_date, t.end_date,
                       t.description, t.rules_json,
                       o.name AS organization_name, o.logo_path AS organization_logo,
                       mfb.storage_path AS banner_path,
                       (SELECT COUNT(*) FROM tournament_teams tt
                        WHERE tt.organization_id = t.organization_id AND tt.tournament_id = t.id
                          AND tt.status IN (\'registered\', \'approved\')) AS teams_count,
                       (SELECT COUNT(*) FROM matches m
                        WHERE m.organization_id = t.organization_id AND m.tournament_id = t.id
                          AND m.visibility = \'public\') AS matches_count
                FROM tournaments t
                INNER JOIN organizations o ON o.id = t.organization_id
                LEFT JOIN media_files mfb ON mfb.organization_id = t.organization_id AND mfb.id = t.banner_media_id
                WHERE o.status = \'active\'
                  AND t.visibility = \'public\'
                  AND t.status IN (\'registration\', \'live\', \'completed\')';

        $params = [];
        $allowedStatuses = ['registration', 'live', 'completed'];
        if (in_array($statusFilter, $allowedStatuses, true)) {
            $sql .= ' AND t.status = :status_filter';
            $params[':status_filter'] = $statusFilter;
        }
        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (t.name LIKE :srch_name OR t.season_label LIKE :srch_season OR o.name LIKE :srch_org)';
            $params[':srch_name'] = $like;
            $params[':srch_season'] = $like;
            $params[':srch_org'] = $like;
        }

        $safeLimit = max(1, min(100, $limit));
        $safeOffset = max(0, $offset);
        $sql .= ' ORDER BY FIELD(t.status, \'live\', \'registration\', \'completed\'), t.start_date DESC, t.id DESC'
              . ' LIMIT ' . $safeLimit . ' OFFSET ' . $safeOffset;

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findPublicTournamentByUuid(string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.uuid, t.organization_id, t.name, t.short_name, t.season_label,
                    t.format, t.ball_type, t.overs_per_innings, t.balls_per_over, t.max_teams,
                    t.points_win, t.points_tie, t.points_no_result, t.points_loss,
                    t.nrr_all_out_full_quota, t.rules_json, t.status, t.start_date, t.end_date,
                    t.description,
                    o.name AS organization_name, o.logo_path AS organization_logo,
                    mfb.storage_path AS banner_path
             FROM tournaments t
             INNER JOIN organizations o ON o.id = t.organization_id
             LEFT JOIN media_files mfb ON mfb.organization_id = t.organization_id AND mfb.id = t.banner_media_id
             WHERE t.uuid = :uuid
               AND o.status = \'active\'
               AND t.visibility = \'public\'
               AND t.status IN (\'registration\', \'live\', \'completed\')
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTournamentTeams(int $orgId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tt.team_id, tt.group_id, t.uuid AS team_uuid, t.name AS team_name,
                    t.short_name, t.city, t.primary_color, mf.storage_path AS logo_path,
                    tg.name AS group_name, ts.advancing_teams_count
             FROM tournament_teams tt
             INNER JOIN teams t ON t.organization_id = tt.organization_id AND t.id = tt.team_id
             LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.logo_media_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = tt.organization_id AND tg.tournament_id = tt.tournament_id AND tg.id = tt.group_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = tg.organization_id AND ts.tournament_id = tg.tournament_id AND ts.id = tg.stage_id
             WHERE tt.organization_id = :org_id AND tt.tournament_id = :tourn_id
               AND tt.status IN (\'registered\', \'approved\')
             ORDER BY COALESCE(tg.sort_order, 0) ASC, t.name ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTournamentMatches(int $orgId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.match_number, m.title, m.stage_id, m.group_id,
                    m.team_a_id, m.team_b_id, m.overs_per_innings, m.balls_per_over,
                    m.max_legal_balls_per_innings, m.status, m.winner_team_id,
                    m.win_margin_runs, m.win_margin_wickets, m.result_summary,
                    m.scheduled_at_utc,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short,
                    mfa.storage_path AS team_a_logo,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short,
                    mfb.storage_path AS team_b_logo,
                    v.name AS venue_name, v.city AS venue_city,
                    ts.name AS stage_name, ts.stage_type, tg.name AS group_name
             FROM matches m
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN media_files mfa ON mfa.organization_id = ta.organization_id AND mfa.id = ta.logo_media_id
             LEFT JOIN media_files mfb ON mfb.organization_id = tb.organization_id AND mfb.id = tb.logo_media_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
             WHERE m.organization_id = :org_id AND m.tournament_id = :tourn_id
               AND m.visibility = \'public\'
             ORDER BY COALESCE(m.match_number, 99999) ASC, m.scheduled_at_utc ASC, m.id ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTournamentInnings(int $orgId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.id, mi.match_id, mi.innings_number, mi.is_super_over,
                    mi.batting_team_id, mi.bowling_team_id, mi.max_legal_balls,
                    mi.status,
                    COALESCE(st.total_runs, 0) AS state_runs,
                    COALESCE(st.wickets_lost, 0) AS state_wickets,
                    COALESCE(st.legal_balls, 0) AS state_legal_balls
             FROM match_innings mi
             INNER JOIN matches m ON m.organization_id = mi.organization_id AND m.tournament_id = mi.tournament_id AND m.id = mi.match_id
             LEFT JOIN innings_state st ON st.organization_id = mi.organization_id AND st.innings_id = mi.id
             WHERE mi.organization_id = :org_id AND mi.tournament_id = :tourn_id
               AND m.visibility = \'public\'
             ORDER BY mi.match_id ASC, mi.innings_number ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTournamentPlayerStats(int $orgId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pms.match_id, pms.innings_id, pms.player_id, pms.team_id,
                    pms.batting_position, pms.runs_scored, pms.balls_faced,
                    pms.fours_hit, pms.sixes_hit, pms.is_out,
                    pms.legal_balls_bowled, pms.maidens_bowled, pms.runs_conceded,
                    pms.wickets_credited, pms.wides_bowled, pms.no_balls_bowled,
                    pms.catches_taken, pms.stumpings_made, pms.run_outs_direct, pms.run_outs_assisted,
                    p.uuid AS player_uuid, p.full_name AS player_name,
                    t.name AS team_name, t.short_name AS team_short
             FROM player_match_statistics pms
             INNER JOIN players p ON p.organization_id = pms.organization_id AND p.id = pms.player_id
             INNER JOIN teams t ON t.organization_id = pms.organization_id AND t.id = pms.team_id
             INNER JOIN matches m ON m.organization_id = pms.organization_id AND m.tournament_id = pms.tournament_id AND m.id = pms.match_id
             WHERE pms.organization_id = :org_id AND pms.tournament_id = :tourn_id
               AND m.visibility = \'public\'
               AND m.status IN (\'live\', \'innings_break\', \'super_over\', \'completed\', \'tied\')
             ORDER BY pms.match_id ASC, pms.innings_id ASC, pms.id ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicAwards(int $orgId, int $tournamentId, ?int $matchId = null): array
    {
        $sql = 'SELECT ta.award_type, ta.award_title, ta.metric_value, ta.notes,
                       p.uuid AS player_uuid, p.full_name AS player_name,
                       t.uuid AS team_uuid, t.name AS team_name, t.short_name AS team_short
                FROM tournament_awards ta
                LEFT JOIN players p ON p.organization_id = ta.organization_id AND p.id = ta.player_id
                LEFT JOIN teams t ON t.organization_id = ta.organization_id AND t.id = ta.team_id
                WHERE ta.organization_id = :org_id AND ta.tournament_id = :tourn_id';
        $params = [':org_id' => $orgId, ':tourn_id' => $tournamentId];
        if ($matchId !== null) {
            $sql .= ' AND ta.match_id = :match_id';
            $params[':match_id'] = $matchId;
        }
        $sql .= ' ORDER BY ta.awarded_at_utc DESC, ta.id DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findPublicMatchByUuid(string $matchUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.organization_id, m.tournament_id, m.stage_id, m.group_id,
                    m.match_number, m.title, m.team_a_id, m.team_b_id,
                    m.scheduled_at_utc, m.overs_per_innings, m.balls_per_over,
                    m.max_legal_balls_per_innings, m.toss_winner_team_id, m.toss_decision,
                    m.status, m.winner_team_id, m.win_margin_runs, m.win_margin_wickets,
                    m.result_summary, m.completed_at_utc,
                    o.name AS organization_name,
                    t.uuid AS tournament_uuid, t.name AS tournament_name, t.short_name AS tournament_short,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                    mfa.storage_path AS team_a_logo,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                    mfb.storage_path AS team_b_logo,
                    tw.name AS toss_winner_name, wn.name AS winner_name,
                    v.name AS venue_name, v.city AS venue_city,
                    ts.name AS stage_name, tg.name AS group_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN organizations o ON o.id = m.organization_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN media_files mfa ON mfa.organization_id = ta.organization_id AND mfa.id = ta.logo_media_id
             LEFT JOIN media_files mfb ON mfb.organization_id = tb.organization_id AND mfb.id = tb.logo_media_id
             LEFT JOIN teams tw ON tw.organization_id = m.organization_id AND tw.id = m.toss_winner_team_id
             LEFT JOIN teams wn ON wn.organization_id = m.organization_id AND wn.id = m.winner_team_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
             WHERE m.uuid = :uuid
               AND o.status = \'active\'
               AND t.visibility = \'public\'
               AND t.status IN (\'registration\', \'live\', \'completed\')
               AND m.visibility = \'public\'
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $matchUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicInningsForMatch(int $orgId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.id, mi.innings_number, mi.is_super_over, mi.batting_team_id, mi.bowling_team_id,
                    mi.max_legal_balls, mi.target_runs, mi.status,
                    COALESCE(st.state_version, 0) AS state_version,
                    st.striker_player_id, st.non_striker_player_id, st.current_bowler_player_id,
                    bt.uuid AS batting_team_uuid, bt.name AS batting_team_name, bt.short_name AS batting_team_short,
                    bwt.uuid AS bowling_team_uuid, bwt.name AS bowling_team_name, bwt.short_name AS bowling_team_short
             FROM match_innings mi
             INNER JOIN teams bt ON bt.organization_id = mi.organization_id AND bt.id = mi.batting_team_id
             INNER JOIN teams bwt ON bwt.organization_id = mi.organization_id AND bwt.id = mi.bowling_team_id
             LEFT JOIN innings_state st ON st.organization_id = mi.organization_id AND st.innings_id = mi.id
             WHERE mi.organization_id = :org_id AND mi.match_id = :match_id
             ORDER BY mi.innings_number ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':match_id' => $matchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listEventsForInnings(int $orgId, int $inningsId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, event_seq, over_number, ball_in_over,
                    striker_player_id, non_striker_player_id, bowler_player_id,
                    is_legal_delivery, is_free_hit, runs_batter, runs_extra, runs_penalty,
                    total_runs, extra_type, is_boundary_four, is_boundary_six,
                    commentary_text, is_reversed
             FROM ball_events
             WHERE organization_id = :org_id AND innings_id = :innings_id AND is_reversed = 0
             ORDER BY event_seq ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':innings_id' => $inningsId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    public function listDismissalsForInnings(int $orgId, int $inningsId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ball_event_id, dismissed_player_id, dismissal_type,
                    bowler_credited, bowler_player_id, fielder_player_id, assistant_fielder_player_id
             FROM ball_dismissals
             WHERE organization_id = :org_id AND innings_id = :innings_id
             ORDER BY id ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':innings_id' => $inningsId]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $grouped[(int) $row['ball_event_id']][] = $row;
        }
        return $grouped;
    }

    /** @return array<int, string> */
    public function listPlayerNamesByIds(int $orgId, array $playerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $playerIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [':org_id' => $orgId];
        foreach ($ids as $idx => $id) {
            $ph = ':pid_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }
        $stmt = Database::connection()->prepare(
            'SELECT id, full_name FROM players WHERE organization_id = :org_id AND id IN (' . implode(', ', $placeholders) . ')'
        );
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $map[(int) $row['id']] = (string) $row['full_name'];
        }
        return $map;
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchSquadPublic(int $orgId, int $matchId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS player_id, p.uuid AS player_uuid, p.full_name,
                    mp.batting_order, mp.is_captain, mp.is_wicket_keeper
             FROM match_players mp
             INNER JOIN players p ON p.organization_id = mp.organization_id AND p.id = mp.player_id
             WHERE mp.organization_id = :org_id AND mp.match_id = :match_id AND mp.team_id = :team_id
               AND mp.is_playing_xi = 1
             ORDER BY COALESCE(mp.batting_order, 99) ASC, p.full_name ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':match_id' => $matchId, ':team_id' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Public Team Profile — accessible ONLY if team belongs to an active org
     * and participates in at least one public tournament. Zero manager_phone exposed.
     *
     * @return array<string, mixed>|null
     */
    public function findPublicTeamByUuid(string $teamUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.uuid, t.organization_id, t.name, t.short_name, t.city,
                    t.primary_color, t.manager_name, mf.storage_path AS logo_path,
                    o.name AS organization_name
             FROM teams t
             INNER JOIN organizations o ON o.id = t.organization_id
             LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.logo_media_id
             WHERE t.uuid = :uuid
               AND o.status = \'active\'
               AND t.status <> \'archived\'
               AND EXISTS (
                   SELECT 1 FROM tournament_teams tt
                   INNER JOIN tournaments tr ON tr.organization_id = tt.organization_id AND tr.id = tt.tournament_id
                   WHERE tt.organization_id = t.organization_id
                     AND tt.team_id = t.id
                     AND tr.visibility = \'public\'
                     AND tr.status IN (\'registration\', \'live\', \'completed\')
               )
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $teamUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTeamSquad(int $orgId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.uuid AS player_uuid, p.full_name, p.batting_style, p.bowling_style,
                    p.player_role, p.city, mf.storage_path AS photo_path,
                    MAX(tp.is_captain) AS is_captain, MAX(tp.is_vice_captain) AS is_vice_captain,
                    MAX(tp.is_wicket_keeper) AS is_wicket_keeper
             FROM team_players tp
             INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             WHERE tp.organization_id = :org_id AND tp.team_id = :team_id
               AND tp.status = \'active\'
               AND (tp.tournament_id IS NULL OR EXISTS (
                   SELECT 1 FROM tournaments tr
                   WHERE tr.organization_id = tp.organization_id
                     AND tr.id = tp.tournament_id
                     AND tr.visibility = \'public\'
                     AND tr.status IN (\'registration\', \'live\', \'completed\')
               ))
             GROUP BY p.id, p.uuid, p.full_name, p.batting_style, p.bowling_style, p.player_role, p.city, mf.storage_path
             ORDER BY MAX(tp.is_captain) DESC, MAX(tp.is_vice_captain) DESC, p.full_name ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':team_id' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTeamMatches(int $orgId, int $teamId, int $limit = 15): array
    {
        $safeLimit = max(1, min(50, $limit));
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.title, m.scheduled_at_utc, m.status, m.result_summary,
                    t.uuid AS tournament_uuid, t.name AS tournament_name,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short,
                    v.name AS venue_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             WHERE m.organization_id = :org_id
               AND (m.team_a_id = :team_a OR m.team_b_id = :team_b)
               AND t.visibility = \'public\'
               AND t.status IN (\'registration\', \'live\', \'completed\')
               AND m.visibility = \'public\'
             ORDER BY COALESCE(m.scheduled_at_utc, m.created_at) DESC, m.id DESC
             LIMIT ' . $safeLimit
        );
        $stmt->execute([':org_id' => $orgId, ':team_a' => $teamId, ':team_b' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTeamTournaments(int $orgId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.uuid, t.name, t.season_label, t.format, t.status, t.start_date
             FROM tournament_teams tt
             INNER JOIN tournaments t ON t.organization_id = tt.organization_id AND t.id = tt.tournament_id
             WHERE tt.organization_id = :org_id AND tt.team_id = :team_id
               AND t.visibility = \'public\'
               AND t.status IN (\'registration\', \'live\', \'completed\')
             ORDER BY t.start_date DESC, t.id DESC'
        );
        $stmt->execute([':org_id' => $orgId, ':team_id' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Public Player Profile — accessible ONLY if player belongs to an active org
     * and has appeared in at least one public tournament squad or public match.
     * ZERO email/phone/DOB exposed.
     *
     * @return array<string, mixed>|null
     */
    public function findPublicPlayerByUuid(string $playerUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.uuid, p.organization_id, p.full_name, p.display_name,
                    p.jersey_number, p.batting_style, p.bowling_style, p.player_role,
                    p.city, mf.storage_path AS photo_path,
                    o.name AS organization_name
             FROM players p
             INNER JOIN organizations o ON o.id = p.organization_id
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             WHERE p.uuid = :uuid
               AND o.status = \'active\'
               AND p.status <> \'archived\'
               AND (
                   EXISTS (
                       SELECT 1 FROM team_players tp
                       INNER JOIN tournament_teams tt ON tt.organization_id = tp.organization_id AND tt.team_id = tp.team_id
                       INNER JOIN tournaments tr ON tr.organization_id = tt.organization_id AND tr.id = tt.tournament_id
                       WHERE tp.organization_id = p.organization_id
                         AND tp.player_id = p.id
                         AND tr.visibility = \'public\'
                         AND tr.status IN (\'registration\', \'live\', \'completed\')
                   )
                   OR EXISTS (
                       SELECT 1 FROM match_players mp
                       INNER JOIN matches m ON m.organization_id = mp.organization_id AND m.id = mp.match_id
                       INNER JOIN tournaments tr2 ON tr2.organization_id = m.organization_id AND tr2.id = m.tournament_id
                       WHERE mp.organization_id = p.organization_id
                         AND mp.player_id = p.id
                         AND m.visibility = \'public\'
                         AND tr2.visibility = \'public\'
                         AND tr2.status IN (\'registration\', \'live\', \'completed\')
                   )
               )
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $playerUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Player career stats strictly aggregated from PUBLIC matches inside PUBLIC tournaments only.
     * Private tournament or unlisted match stats are NEVER mixed into public profiles.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listPublicPlayerStatRows(int $orgId, int $playerId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pms.match_id, pms.innings_id, pms.player_id, pms.team_id,
                    pms.batting_position, pms.runs_scored, pms.balls_faced,
                    pms.fours_hit, pms.sixes_hit, pms.is_out,
                    pms.legal_balls_bowled, pms.maidens_bowled, pms.runs_conceded,
                    pms.wickets_credited, pms.wides_bowled, pms.no_balls_bowled,
                    pms.catches_taken, pms.stumpings_made, pms.run_outs_direct, pms.run_outs_assisted,
                    p.uuid AS player_uuid, p.full_name AS player_name,
                    t.name AS team_name, t.short_name AS team_short
             FROM player_match_statistics pms
             INNER JOIN players p ON p.organization_id = pms.organization_id AND p.id = pms.player_id
             INNER JOIN teams t ON t.organization_id = pms.organization_id AND t.id = pms.team_id
             INNER JOIN matches m ON m.organization_id = pms.organization_id AND m.tournament_id = pms.tournament_id AND m.id = pms.match_id
             INNER JOIN tournaments tr ON tr.organization_id = m.organization_id AND tr.id = m.tournament_id
             WHERE pms.organization_id = :org_id
               AND pms.player_id = :player_id
               AND tr.visibility = \'public\'
               AND tr.status IN (\'registration\', \'live\', \'completed\')
               AND m.visibility = \'public\'
               AND m.status IN (\'live\', \'innings_break\', \'super_over\', \'completed\', \'tied\')
             ORDER BY pms.match_id ASC, pms.innings_id ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':player_id' => $playerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicPlayerTeams(int $orgId, int $playerId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT t.uuid, t.name, t.short_name, t.city, mf.storage_path AS logo_path
             FROM team_players tp
             INNER JOIN teams t ON t.organization_id = tp.organization_id AND t.id = tp.team_id
             INNER JOIN tournament_teams tt ON tt.organization_id = t.organization_id AND tt.team_id = t.id
             INNER JOIN tournaments tr ON tr.organization_id = tt.organization_id AND tr.id = tt.tournament_id
             LEFT JOIN media_files mf ON mf.organization_id = t.organization_id AND mf.id = t.logo_media_id
             WHERE tp.organization_id = :org_id
               AND tp.player_id = :player_id
               AND tr.visibility = \'public\'
               AND tr.status IN (\'registration\', \'live\', \'completed\')
             ORDER BY t.name ASC'
        );
        $stmt->execute([':org_id' => $orgId, ':player_id' => $playerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
