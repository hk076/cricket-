<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Tenant-Scoped Live Scoring Data Access Layer.
 *
 * Uses InnoDB row-level locks (`FOR UPDATE`), distinct PDO named placeholders,
 * and deterministic rebuilding of derived state & player_match_statistics.
 */
final class ScoringRepository
{
    /** @return array<string, mixed>|null */
    public function findMatchForScoring(int $organizationId, string $matchUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.id, m.uuid, m.organization_id, m.tournament_id, m.match_number, m.title,
                    m.team_a_id, m.team_b_id, m.overs_per_innings, m.balls_per_over,
                    m.max_legal_balls_per_innings, m.toss_winner_team_id, m.toss_decision,
                    m.status, m.winner_team_id, m.result_summary,
                    t.name AS tournament_name, t.wide_runs, t.no_ball_runs,
                    t.free_hit_on_no_ball, t.super_over_enabled,
                    ta.uuid AS team_a_uuid, ta.name AS team_a_name, ta.short_name AS team_a_short,
                    tb.uuid AS team_b_uuid, tb.name AS team_b_name, tb.short_name AS team_b_short
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             WHERE m.organization_id = :org_id AND m.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $matchUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listInnings(int $organizationId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.id, mi.uuid, mi.innings_number, mi.is_super_over,
                    mi.batting_team_id, mi.bowling_team_id, mi.max_legal_balls,
                    mi.target_runs, mi.status, mi.started_at_utc, mi.completed_at_utc,
                    bt.name AS batting_team_name, bt.short_name AS batting_team_short,
                    bw.name AS bowling_team_name, bw.short_name AS bowling_team_short
             FROM match_innings mi
             INNER JOIN teams bt ON bt.organization_id = mi.organization_id AND bt.id = mi.batting_team_id
             INNER JOIN teams bw ON bw.organization_id = mi.organization_id AND bw.id = mi.bowling_team_id
             WHERE mi.organization_id = :org_id AND mi.match_id = :match_id
             ORDER BY mi.innings_number ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findInningsByUuid(int $organizationId, int $matchId, string $inningsUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT mi.*, bt.name AS batting_team_name, bt.short_name AS batting_team_short,
                    bw.name AS bowling_team_name, bw.short_name AS bowling_team_short
             FROM match_innings mi
             INNER JOIN teams bt ON bt.organization_id = mi.organization_id AND bt.id = mi.batting_team_id
             INNER JOIN teams bw ON bw.organization_id = mi.organization_id AND bw.id = mi.bowling_team_id
             WHERE mi.organization_id = :org_id AND mi.match_id = :match_id AND mi.uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':uuid' => $inningsUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Acquire InnoDB row-level write lock on innings_state inside an active transaction.
     *
     * @return array<string, mixed>|null
     */
    public function lockInningsState(PDO $pdo, int $organizationId, int $inningsId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT st.*, u.full_name AS controller_name
             FROM innings_state st
             LEFT JOIN users u ON u.id = st.controller_user_id
             WHERE st.organization_id = :org_id AND st.innings_id = :innings_id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findInningsState(int $organizationId, int $inningsId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT st.*, u.full_name AS controller_name
             FROM innings_state st
             LEFT JOIN users u ON u.id = st.controller_user_id
             WHERE st.organization_id = :org_id AND st.innings_id = :innings_id
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findEventByIdempotencyKey(PDO $pdo, int $organizationId, string $idempotencyKey): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id, uuid, innings_id, event_seq, total_runs, is_reversed
             FROM ball_events
             WHERE organization_id = :org_id AND idempotency_key = :ikey
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':ikey' => $idempotencyKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findEventByUuid(PDO $pdo, int $organizationId, int $inningsId, string $eventUuid): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM ball_events
             WHERE organization_id = :org_id AND innings_id = :innings_id AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId, ':uuid' => $eventUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findLatestActiveEvent(PDO $pdo, int $organizationId, int $inningsId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM ball_events
             WHERE organization_id = :org_id AND innings_id = :innings_id AND is_reversed = 0
             ORDER BY event_seq DESC
             LIMIT 1'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listAllEventsForInnings(PDO $pdo, int $organizationId, int $inningsId): array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM ball_events
             WHERE organization_id = :org_id AND innings_id = :innings_id
             ORDER BY event_seq ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<int, array<string, mixed>>> Map ball_event_id => dismissal rows */
    public function listDismissalsForInnings(PDO $pdo, int $organizationId, int $inningsId): array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM ball_dismissals
             WHERE organization_id = :org_id AND innings_id = :innings_id
             ORDER BY id ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $map[(int) $row['ball_event_id']][] = $row;
        }
        return $map;
    }

    /** @return array<int, array<string, mixed>> */
    public function listRevisions(int $organizationId, int $inningsId, int $limit = 30): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = Database::connection()->prepare(
            "SELECT sr.uuid, sr.revision_type, sr.reason, sr.created_at,
                    sr.original_ball_event_id, sr.replacement_ball_event_id,
                    u.full_name AS revised_by_name
             FROM scoring_revisions sr
             INNER JOIN users u ON u.id = sr.revised_by_user_id
             WHERE sr.organization_id = :org_id AND sr.innings_id = :innings_id
             ORDER BY sr.created_at DESC, sr.id DESC
             LIMIT {$safeLimit}"
        );
        $stmt->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Fetch player pool (prefers match_players Playing XI; falls back to active squad).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTeamPlayersForScoring(int $organizationId, int $tournamentId, int $matchId, int $teamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS player_id, p.uuid AS player_uuid, p.full_name, p.player_role,
                    mp.is_playing_xi, mp.is_captain, mp.is_wicket_keeper
             FROM match_players mp
             INNER JOIN players p ON p.organization_id = mp.organization_id AND p.id = mp.player_id
             WHERE mp.organization_id = :org_id AND mp.match_id = :match_id AND mp.team_id = :team_id
               AND mp.is_playing_xi = 1
             ORDER BY COALESCE(mp.batting_order, 99) ASC, p.full_name ASC'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':team_id' => $teamId]);
        $xi = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($xi !== []) {
            return $xi;
        }

        $sq = Database::connection()->prepare(
            'SELECT p.id AS player_id, p.uuid AS player_uuid, p.full_name, p.player_role,
                    1 AS is_playing_xi, tp.is_captain, tp.is_wicket_keeper
             FROM team_players tp
             INNER JOIN players p ON p.organization_id = tp.organization_id AND p.id = tp.player_id
             WHERE tp.organization_id = :org_id AND tp.team_id = :team_id
               AND (tp.tournament_id = :tourn_id OR tp.tournament_id IS NULL)
               AND tp.status = \'active\' AND p.status <> \'archived\'
             GROUP BY p.id, p.uuid, p.full_name, p.player_role, tp.is_captain, tp.is_wicket_keeper
             ORDER BY tp.is_captain DESC, p.full_name ASC'
        );
        $sq->execute([':org_id' => $organizationId, ':team_id' => $teamId, ':tourn_id' => $tournamentId]);
        return $sq->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, string> Map player_id => full_name */
    public function getPlayerNameMap(PDO $pdo, int $organizationId, array $playerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $playerIds), static fn (int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [':org_id' => $organizationId];
        foreach ($ids as $idx => $pid) {
            $ph = ':pid_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $pid;
        }
        $stmt = $pdo->prepare(
            'SELECT id, full_name FROM players WHERE organization_id = :org_id AND id IN (' . implode(', ', $placeholders) . ')'
        );
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $map[(int) $row['id']] = (string) $row['full_name'];
        }
        return $map;
    }

    /**
     * Deterministically replace player_match_statistics for an innings from rebuilt scorecard.
     *
     * @param array<string, mixed> $rebuilt
     */
    public function syncPlayerMatchStats(
        PDO $pdo,
        int $organizationId,
        int $tournamentId,
        int $matchId,
        int $inningsId,
        int $battingTeamId,
        int $bowlingTeamId,
        array $rebuilt
    ): void {
        $del = $pdo->prepare('DELETE FROM player_match_statistics WHERE organization_id = :org_id AND innings_id = :innings_id');
        $del->execute([':org_id' => $organizationId, ':innings_id' => $inningsId]);

        $merged = [];
        foreach ($rebuilt['batting'] ?? [] as $b) {
            $pid = (int) $b['player_id'];
            $merged[$pid] = [
                'team_id'           => $battingTeamId,
                'batting_position'  => (int) $b['batting_position'],
                'runs_scored'       => (int) $b['runs_scored'],
                'balls_faced'       => (int) $b['balls_faced'],
                'fours_hit'         => (int) $b['fours_hit'],
                'sixes_hit'         => (int) $b['sixes_hit'],
                'is_out'            => (int) $b['is_out'],
                'dismissal_summary' => (string) $b['dismissal_summary'],
                'legal_balls_bowled'=> 0,
                'maidens_bowled'    => 0,
                'runs_conceded'     => 0,
                'wickets_credited'  => 0,
                'wides_bowled'      => 0,
                'no_balls_bowled'   => 0,
                'catches_taken'     => 0,
                'stumpings_made'    => 0,
                'run_outs_direct'   => 0,
                'run_outs_assisted' => 0,
            ];
        }

        foreach ($rebuilt['bowling'] ?? [] as $bw) {
            $pid = (int) $bw['player_id'];
            if (!isset($merged[$pid])) {
                $merged[$pid] = [
                    'team_id'           => $bowlingTeamId,
                    'batting_position'  => null,
                    'runs_scored'       => 0,
                    'balls_faced'       => 0,
                    'fours_hit'         => 0,
                    'sixes_hit'         => 0,
                    'is_out'            => 0,
                    'dismissal_summary' => null,
                    'legal_balls_bowled'=> 0,
                    'maidens_bowled'    => 0,
                    'runs_conceded'     => 0,
                    'wickets_credited'  => 0,
                    'wides_bowled'      => 0,
                    'no_balls_bowled'   => 0,
                    'catches_taken'     => 0,
                    'stumpings_made'    => 0,
                    'run_outs_direct'   => 0,
                    'run_outs_assisted' => 0,
                ];
            }
            $merged[$pid]['legal_balls_bowled'] = (int) $bw['legal_balls_bowled'];
            $merged[$pid]['maidens_bowled'] = (int) $bw['maidens_bowled'];
            $merged[$pid]['runs_conceded'] = (int) $bw['runs_conceded'];
            $merged[$pid]['wickets_credited'] = (int) $bw['wickets_credited'];
            $merged[$pid]['wides_bowled'] = (int) $bw['wides_bowled'];
            $merged[$pid]['no_balls_bowled'] = (int) $bw['no_balls_bowled'];
        }

        foreach ($rebuilt['fielding'] ?? [] as $fpid => $f) {
            $pid = (int) $fpid;
            if (!isset($merged[$pid])) {
                $merged[$pid] = [
                    'team_id'           => $bowlingTeamId,
                    'batting_position'  => null,
                    'runs_scored'       => 0,
                    'balls_faced'       => 0,
                    'fours_hit'         => 0,
                    'sixes_hit'         => 0,
                    'is_out'            => 0,
                    'dismissal_summary' => null,
                    'legal_balls_bowled'=> 0,
                    'maidens_bowled'    => 0,
                    'runs_conceded'     => 0,
                    'wickets_credited'  => 0,
                    'wides_bowled'      => 0,
                    'no_balls_bowled'   => 0,
                    'catches_taken'     => 0,
                    'stumpings_made'    => 0,
                    'run_outs_direct'   => 0,
                    'run_outs_assisted' => 0,
                ];
            }
            $merged[$pid]['catches_taken'] = (int) ($f['catches_taken'] ?? 0);
            $merged[$pid]['stumpings_made'] = (int) ($f['stumpings_made'] ?? 0);
            $merged[$pid]['run_outs_direct'] = (int) ($f['run_outs_direct'] ?? 0);
            $merged[$pid]['run_outs_assisted'] = (int) ($f['run_outs_assisted'] ?? 0);
        }

        $ins = $pdo->prepare(
            'INSERT INTO player_match_statistics (
                uuid, organization_id, tournament_id, match_id, innings_id, team_id, player_id,
                batting_position, runs_scored, balls_faced, fours_hit, sixes_hit, is_out, dismissal_summary,
                legal_balls_bowled, maidens_bowled, runs_conceded, wickets_credited, wides_bowled, no_balls_bowled,
                catches_taken, stumpings_made, run_outs_direct, run_outs_assisted
            ) VALUES (
                :uuid, :org_id, :tourn_id, :match_id, :innings_id, :team_id, :player_id,
                :bpos, :runs, :bf, :fours, :sixes, :is_out, :dsummary,
                :lbb, :maidens, :conceded, :wkts, :wides, :nbs,
                :catches, :stumpings, :ro_dir, :ro_asst
            )'
        );

        foreach ($merged as $pid => $st) {
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));

            $ins->execute([
                ':uuid'       => $uuid,
                ':org_id'     => $organizationId,
                ':tourn_id'   => $tournamentId,
                ':match_id'   => $matchId,
                ':innings_id' => $inningsId,
                ':team_id'    => $st['team_id'],
                ':player_id'  => $pid,
                ':bpos'       => $st['batting_position'],
                ':runs'       => $st['runs_scored'],
                ':bf'         => $st['balls_faced'],
                ':fours'      => $st['fours_hit'],
                ':sixes'      => $st['sixes_hit'],
                ':is_out'     => $st['is_out'],
                ':dsummary'   => $st['dismissal_summary'] !== null ? mb_substr($st['dismissal_summary'], 0, 180) : null,
                ':lbb'        => $st['legal_balls_bowled'],
                ':maidens'    => $st['maidens_bowled'],
                ':conceded'   => $st['runs_conceded'],
                ':wkts'       => $st['wickets_credited'],
                ':wides'      => $st['wides_bowled'],
                ':nbs'        => $st['no_balls_bowled'],
                ':catches'    => $st['catches_taken'],
                ':stumpings'  => $st['stumpings_made'],
                ':ro_dir'     => $st['run_outs_direct'],
                ':ro_asst'    => $st['run_outs_assisted'],
            ]);
        }
    }

    /** @param array<string, mixed> $payload */
    public function appendOutbox(
        PDO $pdo,
        int $organizationId,
        int $matchId,
        ?int $inningsId,
        ?int $ballEventId,
        string $eventType,
        array $payload
    ): void {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));

        $stmt = $pdo->prepare(
            'INSERT INTO match_event_outbox (uuid, organization_id, match_id, innings_id, ball_event_id, event_type, payload_json, status)
             VALUES (:uuid, :org_id, :match_id, :innings_id, :ball_id, :type, :payload, \'pending\')'
        );
        $stmt->execute([
            ':uuid'       => $uuid,
            ':org_id'     => $organizationId,
            ':match_id'   => $matchId,
            ':innings_id' => $inningsId,
            ':ball_id'    => $ballEventId,
            ':type'       => $eventType,
            ':payload'    => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);
    }
}
