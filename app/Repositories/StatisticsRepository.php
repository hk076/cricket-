<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Statistics, Points Table & Awards Repository.
 * Uses distinct PDO named placeholders and strictly enforces `organization_id`
 * on every query. Never calculates from manual totals when `ball_events` exist.
 */
final class StatisticsRepository
{
    /** @return array<int, array<string, mixed>> */
    public function listTournaments(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, short_name, season_label, format, status,
                    overs_per_innings, balls_per_over,
                    points_win, points_tie, points_no_result, points_loss,
                    nrr_all_out_full_quota, rules_json
             FROM tournaments
             WHERE organization_id = :org_id AND status <> \'archived\'
             ORDER BY FIELD(status, \'live\', \'registration\', \'completed\', \'draft\'), start_date DESC, id DESC'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findTournamentByUuid(int $organizationId, string $tournamentUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, short_name, season_label, format, status,
                    overs_per_innings, balls_per_over,
                    points_win, points_tie, points_no_result, points_loss,
                    nrr_all_out_full_quota, rules_json
             FROM tournaments
             WHERE organization_id = :org_id AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $tournamentUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findTournamentById(int $organizationId, int $tournamentId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, short_name, season_label, format, status,
                    overs_per_innings, balls_per_over,
                    points_win, points_tie, points_no_result, points_loss,
                    nrr_all_out_full_quota, rules_json
             FROM tournaments
             WHERE organization_id = :org_id AND id = :id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':id' => $tournamentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listTournamentTeams(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT tt.team_id, tt.group_id, t.uuid AS team_uuid, t.name AS team_name,
                    t.short_name, tg.name AS group_name, tg.stage_id, ts.advancing_teams_count
             FROM tournament_teams tt
             INNER JOIN teams t ON t.organization_id = tt.organization_id AND t.id = tt.team_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = tt.organization_id AND tg.tournament_id = tt.tournament_id AND tg.id = tt.group_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = tg.organization_id AND ts.tournament_id = tg.tournament_id AND ts.id = tg.stage_id
             WHERE tt.organization_id = :org_id AND tt.tournament_id = :tourn_id
             ORDER BY COALESCE(tg.sort_order, 0) ASC, t.name ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchesForTournament(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.tournament_id, m.stage_id, m.group_id, m.match_number, m.title,
                    m.team_a_id, m.team_b_id, m.overs_per_innings, m.balls_per_over,
                    m.max_legal_balls_per_innings, m.status, m.winner_team_id,
                    m.win_margin_runs, m.win_margin_wickets, m.result_summary,
                    m.scheduled_at_utc, ts.stage_type,
                    ta.name AS team_a_name, ta.short_name AS team_a_short,
                    tb.name AS team_b_name, tb.short_name AS team_b_short
             FROM matches m
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
             WHERE m.organization_id = :org_id AND m.tournament_id = :tourn_id
             ORDER BY m.match_number ASC, m.id ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listInningsForTournament(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.id, mi.match_id, mi.innings_number, mi.is_super_over,
                    mi.batting_team_id, mi.bowling_team_id, mi.max_legal_balls,
                    mi.status, st.total_runs AS state_runs, st.wickets_lost AS state_wickets,
                    st.legal_balls AS state_legal_balls, st.wickets_cap AS state_wickets_cap
             FROM match_innings mi
             LEFT JOIN innings_state st ON st.organization_id = mi.organization_id AND st.innings_id = mi.id
             WHERE mi.organization_id = :org_id AND mi.tournament_id = :tourn_id
             ORDER BY mi.match_id ASC, mi.innings_number ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findMatchForScorecard(int $organizationId, string $matchUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.*, t.uuid AS tournament_uuid, t.name AS tournament_name,
                    t.points_win, t.points_tie, t.points_no_result, t.nrr_all_out_full_quota,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short,
                    tw.name AS toss_winner_name, wn.name AS winner_name,
                    v.name AS venue_name, v.city AS venue_city,
                    ts.name AS stage_name, tg.name AS group_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN teams tw ON tw.organization_id = m.organization_id AND tw.id = m.toss_winner_team_id
             LEFT JOIN teams wn ON wn.organization_id = m.organization_id AND wn.id = m.winner_team_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             LEFT JOIN tournament_stages ts ON ts.organization_id = m.organization_id AND ts.tournament_id = m.tournament_id AND ts.id = m.stage_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = m.organization_id AND tg.tournament_id = m.tournament_id AND tg.id = m.group_id
             WHERE m.organization_id = :org_id AND m.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $matchUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchSquadNames(int $organizationId, int $matchId, int $teamId): array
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
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':team_id' => $teamId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Fetch stored points_table rows with team and group metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listStoredPointsTable(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pt.*, t.uuid AS team_uuid, t.name AS team_name, t.short_name,
                    tg.name AS group_name
             FROM points_table pt
             INNER JOIN teams t ON t.organization_id = pt.organization_id AND t.id = pt.team_id
             LEFT JOIN tournament_groups tg ON tg.organization_id = pt.organization_id AND tg.tournament_id = pt.tournament_id AND tg.id = pt.group_id
             WHERE pt.organization_id = :org_id AND pt.tournament_id = :tourn_id
             ORDER BY COALESCE(tg.sort_order, 0) ASC, pt.points DESC, pt.nrr DESC, pt.won DESC, t.name ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Replace points_table rows for a tournament inside an active PDO transaction.
     *
     * @param array<int, array<string, mixed>> $standings
     */
    public function replacePointsTable(PDO $pdo, int $organizationId, int $tournamentId, array $standings): void
    {
        $del = $pdo->prepare('DELETE FROM points_table WHERE organization_id = :org_id AND tournament_id = :tourn_id');
        $del->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);

        if ($standings === []) {
            return;
        }

        $ins = $pdo->prepare(
            'INSERT INTO points_table (
                uuid, organization_id, tournament_id, group_id, team_id,
                played, won, lost, tied, no_result, points,
                runs_scored, legal_balls_faced, runs_conceded, legal_balls_bowled, nrr
            ) VALUES (
                :uuid, :org_id, :tourn_id, :group_id, :team_id,
                :played, :won, :lost, :tied, :no_result, :points,
                :runs_scored, :lbf, :runs_conceded, :lbb, :nrr
            )'
        );

        foreach ($standings as $row) {
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));

            $ins->execute([
                ':uuid'          => $uuid,
                ':org_id'        => $organizationId,
                ':tourn_id'      => $tournamentId,
                ':group_id'      => $row['group_id'] ?? null,
                ':team_id'       => (int) $row['team_id'],
                ':played'        => (int) $row['played'],
                ':won'           => (int) $row['won'],
                ':lost'          => (int) $row['lost'],
                ':tied'          => (int) $row['tied'],
                ':no_result'     => (int) $row['no_result'],
                ':points'        => (float) $row['points'],
                ':runs_scored'   => (int) $row['runs_scored'],
                ':lbf'           => (int) $row['legal_balls_faced'],
                ':runs_conceded' => (int) $row['runs_conceded'],
                ':lbb'           => (int) $row['legal_balls_bowled'],
                ':nrr'           => (float) $row['nrr'],
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listPlayerStatsForTournament(int $organizationId, int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pms.*, p.uuid AS player_uuid, p.full_name AS player_name,
                    t.name AS team_name, t.short_name AS team_short
             FROM player_match_statistics pms
             INNER JOIN players p ON p.organization_id = pms.organization_id AND p.id = pms.player_id
             INNER JOIN teams t ON t.organization_id = pms.organization_id AND t.id = pms.team_id
             INNER JOIN matches m ON m.organization_id = pms.organization_id AND m.tournament_id = pms.tournament_id AND m.id = pms.match_id
             WHERE pms.organization_id = :org_id AND pms.tournament_id = :tourn_id
               AND m.status IN (\'live\', \'innings_break\', \'super_over\', \'completed\', \'tied\')
             ORDER BY pms.match_id ASC, pms.innings_id ASC, pms.id ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':tourn_id' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listAwards(int $organizationId, int $tournamentId, ?int $matchId = null): array
    {
        $sql = 'SELECT ta.*, p.uuid AS player_uuid, p.full_name AS player_name,
                       t.uuid AS team_uuid, t.name AS team_name, t.short_name AS team_short,
                       m.uuid AS match_uuid, m.match_number, m.title AS match_title
                FROM tournament_awards ta
                LEFT JOIN players p ON p.organization_id = ta.organization_id AND p.id = ta.player_id
                LEFT JOIN teams t ON t.organization_id = ta.organization_id AND t.id = ta.team_id
                LEFT JOIN matches m ON m.organization_id = ta.organization_id AND m.tournament_id = ta.tournament_id AND m.id = ta.match_id
                WHERE ta.organization_id = :org_id AND ta.tournament_id = :tourn_id';
        $params = [':org_id' => $organizationId, ':tourn_id' => $tournamentId];
        if ($matchId !== null) {
            $sql .= ' AND ta.match_id = :match_id';
            $params[':match_id'] = $matchId;
        }
        $sql .= ' ORDER BY ta.awarded_at_utc DESC, ta.id DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listOrgPlayersForAward(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, full_name FROM players WHERE organization_id = :org_id AND status <> \'archived\' ORDER BY full_name ASC LIMIT 500'
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findPlayerByUuid(int $organizationId, string $playerUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, full_name FROM players WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $playerUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findTeamByUuid(int $organizationId, string $teamUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name FROM teams WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $teamUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}
