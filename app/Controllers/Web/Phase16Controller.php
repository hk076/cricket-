<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DlsCalculator;
use App\Services\IplProHelper;
use App\Services\MediaUploadHelper;
use App\Services\Phase15Helper;
use PDO;

/**
 * Phase 16 — IPL Pro Engine Controller:
 * - Real Wagon Wheel / Pitch Map / Manhattan / Partnership / Win Prob / FOW JSON API
 * - Public IPL-style MVP / Fantasy Points Leaderboard (/mvp)
 * - DRS Reviews, Impact Player / Concussion Sub, Strategic Timeout, Over-Rate Penalty
 * - One-Click DLS v2 Apply to Live Match
 * - Shot/Ball Telemetry Tagging for latest ball_events row
 * - Secure Sponsor Logo Image Upload (PNG/JPG/WebP)
 */
final class Phase16Controller
{
    private function orgId(): int
    {
        return (int) (TenantContext::organizationId() ?? 0);
    }

    private function userId(): int
    {
        return (int) (Session::get('auth_user_id') ?? 0);
    }

    /* ===================== 1. PUBLIC IPL MVP LEADERBOARD ===================== */

    public function mvpLeaderboard(Request $request): Response
    {
        $pdo = Database::connection();
        $stmt = $pdo->query(
            "SELECT p.uuid AS player_uuid, p.full_name, p.player_role,
                    mf.storage_path AS photo_path,
                    t.name AS team_name, t.short_name AS team_short, t.primary_color AS team_color,
                    COUNT(DISTINCT s.match_id) AS matches_played,
                    COALESCE(SUM(s.runs_scored), 0) AS runs_scored,
                    COALESCE(SUM(s.balls_faced), 0) AS balls_faced,
                    COALESCE(SUM(s.fours_hit), 0) AS fours_hit,
                    COALESCE(SUM(s.sixes_hit), 0) AS sixes_hit,
                    COALESCE(SUM(s.wickets_credited), 0) AS wickets_credited,
                    COALESCE(SUM(s.maidens_bowled), 0) AS maidens_bowled,
                    COALESCE(SUM(s.runs_conceded), 0) AS runs_conceded,
                    COALESCE(SUM(s.legal_balls_bowled), 0) AS legal_balls_bowled,
                    COALESCE(SUM(s.catches_taken), 0) AS catches_taken,
                    COALESCE(SUM(s.stumpings_made), 0) AS stumpings_made,
                    COALESCE(SUM(s.run_outs_direct), 0) AS run_outs_direct,
                    COALESCE(SUM(s.run_outs_assisted), 0) AS run_outs_assisted
             FROM player_match_statistics s
             INNER JOIN players p ON p.id = s.player_id
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             INNER JOIN teams t ON t.id = s.team_id
             INNER JOIN tournaments tr ON tr.id = s.tournament_id AND tr.visibility = 'public'
             GROUP BY p.id, p.uuid, p.full_name, p.player_role, mf.storage_path, t.name, t.short_name, t.primary_color
             LIMIT 100"
        );
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($rows as &$r) {
            $r['mvp_points'] = IplProHelper::calculateMvpPoints($r);
        }
        unset($r);
        usort($rows, static fn (array $a, array $b): int => ($b['mvp_points'] <=> $a['mvp_points']));

        return Response::view('public/mvp', [
            'title'   => 'IPL-Style MVP & Fantasy Points Leaderboard — HK Cricket Live',
            'leaders' => array_slice($rows, 0, 40),
        ]);
    }

    /* ===================== 2. PUBLIC PRO ANALYTICS API ===================== */

    public function matchProApi(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $pdo = Database::connection();
        $mStmt = $pdo->prepare(
            "SELECT m.*, ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                    tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                    v.name AS venue_name
             FROM matches m
             INNER JOIN tournaments t ON t.id = m.tournament_id AND t.visibility = 'public'
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             LEFT JOIN venues v ON v.id = m.venue_id
             WHERE m.uuid = :uuid LIMIT 1"
        );
        $mStmt->execute([':uuid' => $uuid]);
        $match = $mStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($match)) {
            return Response::json(false, 'Match not found', [], [], 404);
        }
        $matchId = (int) $match['id'];

        // Fetch innings & ball_events with real Wagon Wheel + Pitch Map coordinates
        $innStmt = $pdo->prepare(
            'SELECT mi.id, mi.innings_number, mi.target_runs, mi.max_legal_balls,
                    tm.short_name, tm.primary_color
             FROM match_innings mi
             INNER JOIN teams tm ON tm.id = mi.batting_team_id
             WHERE mi.match_id = :mid AND mi.is_super_over = 0
             ORDER BY mi.innings_number ASC LIMIT 2'
        );
        $innStmt->execute([':mid' => $matchId]);
        $inningsList = $innStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $wagonPoints = [];
        $pitchPoints = [];
        $manhattan = [];
        $partnerships = [];
        $fow = [];
        $chaseOvers = [];
        $targetForCurve = 0;
        $latestAlert = null;
        $latestOverNo = 0;

        foreach ($inningsList as $inn) {
            $iid = (int) $inn['id'];
            $isChase = ((int) $inn['innings_number'] === 2);
            if ($isChase && $inn['target_runs'] !== null) {
                $targetForCurve = (int) $inn['target_runs'];
            }

            $bStmt = $pdo->prepare(
                'SELECT be.over_number, be.ball_in_over, be.total_runs, be.runs_batter, be.is_boundary_four,
                        be.is_boundary_six, be.wagon_x, be.wagon_y, be.pitch_x, be.pitch_y,
                        be.shot_type, be.ball_speed_kmph, be.commentary_text, be.extra_type,
                        be.striker_player_id,
                        w.dismissal_type
                 FROM ball_events be
                 LEFT JOIN ball_dismissals w ON w.ball_event_id = be.id
                 WHERE be.innings_id = :iid AND be.is_reversed = 0
                 ORDER BY be.event_seq ASC'
            );
            $bStmt->execute([':iid' => $iid]);
            $balls = $bStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $overBuckets = [];
            $cumRuns = 0;
            $wktsCount = 0;
            $partRuns = 0;
            $partBalls = 0;
            $partStartWkt = 1;
            $batterTotals = [];
            $consecWkts = 0;

            foreach ($balls as $b) {
                $ov = (int) $b['over_number'];
                $latestOverNo = $ov;
                $runs = (int) $b['total_runs'];
                $isWkt = !empty($b['dismissal_type']);
                $cumRuns += $runs;
                $partRuns += $runs;
                if (!in_array((string) $b['extra_type'], ['wide', 'no_ball', 'penalty'], true)) {
                    $partBalls++;
                }

                $sid = (int) $b['striker_player_id'];
                $batterTotals[$sid] = ($batterTotals[$sid] ?? 0) + (int) $b['runs_batter'];

                if (!isset($overBuckets[$ov])) {
                    $overBuckets[$ov] = ['over' => $ov + 1, 'runs' => 0, 'wickets' => 0];
                }
                $overBuckets[$ov]['runs'] += $runs;
                if ($isWkt) {
                    $overBuckets[$ov]['wickets']++;
                    $wktsCount++;
                    $consecWkts++;
                    $fow[] = ['label' => "{$wktsCount}-{$cumRuns}", 'over' => ($ov) . '.' . ((int) $b['ball_in_over']), 'team' => (string) $inn['short_name']];
                    $partnerships[] = ['label' => (string) $inn['short_name'] . " W{$partStartWkt}", 'runs' => $partRuns, 'balls' => $partBalls];
                    $partRuns = 0; $partBalls = 0; $partStartWkt = $wktsCount + 1;
                } else {
                    $consecWkts = 0;
                }

                if ($b['wagon_x'] !== null && $b['wagon_y'] !== null) {
                    $wagonPoints[] = [
                        'x'     => (int) $b['wagon_x'],
                        'y'     => (int) $b['wagon_y'],
                        'runs'  => (int) $b['runs_batter'],
                        'is4'   => !empty($b['is_boundary_four']),
                        'is6'   => !empty($b['is_boundary_six']),
                        'isW'   => $isWkt,
                        'shot'  => (string) ($b['shot_type'] ?? ''),
                        'speed' => $b['ball_speed_kmph'] !== null ? (float) $b['ball_speed_kmph'] : null,
                    ];
                }
                if ($b['pitch_x'] !== null && $b['pitch_y'] !== null) {
                    $pitchPoints[] = [
                        'x'     => (int) $b['pitch_x'],
                        'y'     => (int) $b['pitch_y'],
                        'isW'   => $isWkt,
                        'isB'   => !empty($b['is_boundary_four']) || !empty($b['is_boundary_six']),
                        'speed' => $b['ball_speed_kmph'] !== null ? (float) $b['ball_speed_kmph'] : null,
                    ];
                }

                $alert = IplProHelper::detectBroadcastAlert(
                    ['is_wicket' => $isWkt, 'is_boundary_four' => $b['is_boundary_four'], 'is_boundary_six' => $b['is_boundary_six'], 'runs_batter' => $b['runs_batter'], 'commentary_text' => $b['commentary_text']],
                    $batterTotals[$sid],
                    $consecWkts
                );
                if ($alert !== null) {
                    $latestAlert = $alert;
                }
            }

            if ($partRuns > 0 || $partBalls > 0) {
                $partnerships[] = ['label' => (string) $inn['short_name'] . " W{$partStartWkt}*", 'runs' => $partRuns, 'balls' => $partBalls];
            }

            $ovCum = 0;
            $innManhattan = [];
            foreach ($overBuckets as $ob) {
                $ovCum += $ob['runs'];
                $innManhattan[] = $ob;
                if ($isChase) {
                    $chaseOvers[] = ['over' => $ob['over'], 'runs' => $ovCum, 'wickets' => $ob['wickets']];
                }
            }
            $manhattan[] = [
                'team'  => (string) $inn['short_name'],
                'color' => (string) ($inn['primary_color'] ?: ($isChase ? '#f97316' : '#0ea5e9')),
                'overs' => $innManhattan,
            ];
        }

        // Substitutions & DRS logs
        $subStmt = $pdo->prepare(
            'SELECT s.sub_type, s.reason, p_out.full_name AS player_out, p_in.full_name AS player_in, tm.short_name AS team_short
             FROM match_substitutions s
             INNER JOIN teams tm ON tm.id = s.team_id
             LEFT JOIN players p_out ON p_out.id = s.player_out_id
             INNER JOIN players p_in ON p_in.id = s.player_in_id
             WHERE s.match_id = :mid ORDER BY s.id DESC'
        );
        $subStmt->execute([':mid' => $matchId]);

        $drsStmt = $pdo->prepare(
            'SELECT r.review_type, r.decision, r.over_label, tm.short_name AS team_short
             FROM match_drs_reviews r
             INNER JOIN teams tm ON tm.id = r.team_id
             WHERE r.match_id = :mid ORDER BY r.id DESC LIMIT 10'
        );
        $drsStmt->execute([':mid' => $matchId]);

        // Venue Average 1st Innings Score
        $venueAvg = null;
        if (!empty($match['venue_id'])) {
            $vaStmt = $pdo->prepare(
                'SELECT ROUND(AVG(ist.total_runs)) FROM match_innings mi
                 INNER JOIN innings_state ist ON ist.innings_id = mi.id
                 INNER JOIN matches m ON m.id = mi.match_id
                 WHERE m.venue_id = :vid AND mi.innings_number = 1 AND mi.is_super_over = 0 AND ist.total_runs > 0'
            );
            $vaStmt->execute([':vid' => (int) $match['venue_id']]);
            $v = $vaStmt->fetchColumn();
            if ($v !== false && $v !== null) {
                $venueAvg = (int) $v;
            }
        }

        // Team Recent Form (last 5 completed matches)
        $formOf = static function (int $tid) use ($pdo): array {
            $fStmt = $pdo->prepare(
                "SELECT status, winner_team_id FROM matches
                 WHERE (team_a_id = :t1 OR team_b_id = :t2) AND status IN ('completed','tied','no_result')
                 ORDER BY completed_at_utc DESC, id DESC LIMIT 5"
            );
            $fStmt->execute([':t1' => $tid, ':t2' => $tid]);
            $res = [];
            foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                if ($row['status'] === 'tied') $res[] = 'T';
                elseif ($row['status'] === 'no_result') $res[] = 'NR';
                elseif ((int) ($row['winner_team_id'] ?? 0) === $tid) $res[] = 'W';
                else $res[] = 'L';
            }
            return IplProHelper::buildFormStrip($res, 5);
        };

        return Response::json(true, 'OK', [
            'powerplay'       => IplProHelper::detectPowerplay($latestOverNo, (int) ($match['powerplay_overs'] ?? 6)),
            'drs'             => [
                'team_a_short' => (string) $match['team_a_short'],
                'team_a_left'  => (int) ($match['drs_left_team_a'] ?? 2),
                'team_b_short' => (string) $match['team_b_short'],
                'team_b_left'  => (int) ($match['drs_left_team_b'] ?? 2),
                'reviews'      => $drsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            ],
            'timeouts'        => [
                'team_a' => !empty($match['strategic_timeout_taken_a']),
                'team_b' => !empty($match['strategic_timeout_taken_b']),
            ],
            'over_rate_penalty' => [
                'team_a' => !empty($match['slow_over_rate_penalty_a']),
                'team_b' => !empty($match['slow_over_rate_penalty_b']),
            ],
            'dls'             => ['applied' => !empty($match['dls_applied']), 'note' => (string) ($match['dls_note'] ?? '')],
            'max_overs_bowler'=> $match['max_overs_per_bowler'] !== null ? (int) $match['max_overs_per_bowler'] : null,
            'substitutions'   => $subStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'wagon_points'    => $wagonPoints,
            'pitch_points'    => $pitchPoints,
            'manhattan'       => $manhattan,
            'partnerships'    => $partnerships,
            'fow'             => $fow,
            'win_prob_curve'  => IplProHelper::buildWinProbabilityCurve($chaseOvers, $targetForCurve, (int) ($match['overs_per_innings'] ?? 20)),
            'broadcast_alert' => $latestAlert,
            'venue_avg_1st'   => $venueAvg,
            'form'            => [
                'team_a' => $formOf((int) $match['team_a_id']),
                'team_b' => $formOf((int) $match['team_b_id']),
            ],
        ]);
    }

    /* ===================== 3. SCORING PANEL IPL PRO ACTIONS ===================== */

    public function recordDrs(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $match = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($match)) {
            Session::flash('error', 'Match not found.');
            return Response::redirect('/scoring');
        }
        $side = ($request->body['team_side'] ?? 'a') === 'b' ? 'b' : 'a';
        $teamId = (int) ($side === 'b' ? $match['team_b_id'] : $match['team_a_id']);
        $type = in_array((string) ($request->body['review_type'] ?? ''), ['lbw', 'caught_behind', 'wide_noball', 'run_out_stumping', 'other'], true)
            ? (string) $request->body['review_type'] : 'lbw';
        $decision = in_array((string) ($request->body['decision'] ?? ''), ['retained', 'lost', 'umpires_call'], true)
            ? (string) $request->body['decision'] : 'umpires_call';
        $overLabel = mb_substr(trim((string) ($request->body['over_label'] ?? '')), 0, 16);

        $pdo->prepare(
            'INSERT INTO match_drs_reviews (uuid, organization_id, match_id, team_id, review_type, decision, over_label, created_by_user_id)
             VALUES (:uuid, :org_id, :mid, :tid, :type, :dec, :ov, :uid)'
        )->execute([
            ':uuid'   => Phase15Helper::buildUuidV4(),
            ':org_id' => $orgId,
            ':mid'    => (int) $match['id'],
            ':tid'    => $teamId,
            ':type'   => $type,
            ':dec'    => $decision,
            ':ov'     => $overLabel !== '' ? $overLabel : null,
            ':uid'    => $this->userId(),
        ]);

        if ($decision === 'lost') {
            $col = $side === 'b' ? 'drs_left_team_b' : 'drs_left_team_a';
            $pdo->prepare("UPDATE matches SET {$col} = GREATEST(0, {$col} - 1) WHERE id = :mid AND organization_id = :org_id")
                ->execute([':mid' => (int) $match['id'], ':org_id' => $orgId]);
        }

        Session::flash('success', 'DRS review logged (' . strtoupper(str_replace('_', ' ', $decision)) . ').');
        return Response::redirect('/scoring/' . urlencode($uuid));
    }

    public function recordSubstitution(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $match = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($match)) {
            return Response::redirect('/scoring');
        }
        $side = ($request->body['team_side'] ?? 'a') === 'b' ? 'b' : 'a';
        $teamId = (int) ($side === 'b' ? $match['team_b_id'] : $match['team_a_id']);
        $subType = in_array((string) ($request->body['sub_type'] ?? ''), ['impact_player', 'concussion_sub', 'twelfth_man'], true)
            ? (string) $request->body['sub_type'] : 'impact_player';
        $pOut = (int) ($request->body['player_out_id'] ?? 0);
        $pIn = (int) ($request->body['player_in_id'] ?? 0);
        $reason = mb_substr(trim((string) ($request->body['reason'] ?? '')), 0, 200);

        if ($pIn <= 0) {
            Session::flash('error', 'Select the incoming player for substitution.');
            return Response::redirect('/scoring/' . urlencode($uuid));
        }

        $pdo->prepare(
            'INSERT INTO match_substitutions (uuid, organization_id, match_id, team_id, sub_type, player_out_id, player_in_id, reason, created_by_user_id)
             VALUES (:uuid, :org_id, :mid, :tid, :st, :pout, :pin, :reason, :uid)'
        )->execute([
            ':uuid'   => Phase15Helper::buildUuidV4(),
            ':org_id' => $orgId,
            ':mid'    => (int) $match['id'],
            ':tid'    => $teamId,
            ':st'     => $subType,
            ':pout'   => $pOut > 0 ? $pOut : null,
            ':pin'    => $pIn,
            ':reason' => $reason !== '' ? $reason : null,
            ':uid'    => $this->userId(),
        ]);

        Session::flash('success', ucwords(str_replace('_', ' ', $subType)) . ' recorded!');
        return Response::redirect('/scoring/' . urlencode($uuid));
    }

    public function proControl(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();
        $action = (string) ($request->body['action'] ?? '');

        $map = [
            'timeout_a' => 'strategic_timeout_taken_a',
            'timeout_b' => 'strategic_timeout_taken_b',
            'penalty_a' => 'slow_over_rate_penalty_a',
            'penalty_b' => 'slow_over_rate_penalty_b',
        ];
        if (isset($map[$action])) {
            $col = $map[$action];
            $pdo->prepare("UPDATE matches SET {$col} = IF({$col} = 1, 0, 1) WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1")
                ->execute([':org_id' => $orgId, ':uuid' => $uuid]);
            Session::flash('success', 'Match pro control updated.');
        } elseif ($action === 'rules') {
            $pp = max(0, min(20, (int) ($request->body['powerplay_overs'] ?? 6)));
            $cap = trim((string) ($request->body['max_overs_per_bowler'] ?? ''));
            $capVal = $cap !== '' ? max(1, min(20, (int) $cap)) : null;
            $pdo->prepare('UPDATE matches SET powerplay_overs = :pp, max_overs_per_bowler = :cap WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1')
                ->execute([':pp' => $pp, ':cap' => $capVal, ':org_id' => $orgId, ':uuid' => $uuid]);
            Session::flash('success', 'Powerplay & bowler over cap updated.');
        }
        return Response::redirect('/scoring/' . urlencode($uuid));
    }

    public function tagLatestBall(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();

        $mStmt = $pdo->prepare('SELECT id FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $mStmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $matchId = (int) ($mStmt->fetchColumn() ?: 0);
        if ($matchId <= 0) {
            return Response::json(false, 'Match not found', [], [], 404);
        }

        $bStmt = $pdo->prepare('SELECT id, runs_batter, extra_type, is_boundary_four, is_boundary_six, commentary_text FROM ball_events WHERE organization_id = :org_id AND match_id = :mid AND is_reversed = 0 ORDER BY id DESC LIMIT 1');
        $bStmt->execute([':org_id' => $orgId, ':mid' => $matchId]);
        $ball = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($ball)) {
            return Response::json(false, 'Record a ball first', [], [], 422);
        }

        $wx = isset($request->body['wagon_x']) && $request->body['wagon_x'] !== '' ? max(-100, min(100, (int) $request->body['wagon_x'])) : null;
        $wy = isset($request->body['wagon_y']) && $request->body['wagon_y'] !== '' ? max(-100, min(100, (int) $request->body['wagon_y'])) : null;
        $px = isset($request->body['pitch_x']) && $request->body['pitch_x'] !== '' ? max(-100, min(100, (int) $request->body['pitch_x'])) : null;
        $py = isset($request->body['pitch_y']) && $request->body['pitch_y'] !== '' ? max(0, min(100, (int) $request->body['pitch_y'])) : null;
        $shot = array_key_exists((string) ($request->body['shot_type'] ?? ''), IplProHelper::SHOT_TYPES) ? (string) $request->body['shot_type'] : null;
        $speed = isset($request->body['ball_speed_kmph']) && (float) $request->body['ball_speed_kmph'] > 0 ? min(170.0, (float) $request->body['ball_speed_kmph']) : null;

        $rich = IplProHelper::generateRichCommentary(array_merge($ball, ['shot_type' => $shot, 'ball_speed_kmph' => $speed]));

        $pdo->prepare(
            'UPDATE ball_events SET wagon_x = :wx, wagon_y = :wy, pitch_x = :px, pitch_y = :py, shot_type = :shot, ball_speed_kmph = :spd, commentary_text = :cmt WHERE id = :id'
        )->execute([
            ':wx' => $wx, ':wy' => $wy, ':px' => $px, ':py' => $py,
            ':shot' => $shot, ':spd' => $speed, ':cmt' => $rich, ':id' => (int) $ball['id'],
        ]);

        return Response::json(true, 'Shot & Hawk-Eye data saved on latest ball!', []);
    }

    public function applyDls(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();

        $mStmt = $pdo->prepare('SELECT * FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $mStmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $match = $mStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($match)) {
            return Response::redirect('/scoring');
        }
        $revOvers = max(1, min(50, (int) ($request->body['revised_overs'] ?? $match['overs_per_innings'])));
        $target = max(1, (int) ($request->body['revised_target'] ?? 1));
        $note = mb_substr(trim((string) ($request->body['dls_note'] ?? "DLS Revised: {$target} in {$revOvers} overs")), 0, 255);

        $pdo->prepare('UPDATE matches SET dls_applied = 1, dls_note = :note WHERE id = :mid AND organization_id = :org_id')
            ->execute([':note' => $note, ':mid' => (int) $match['id'], ':org_id' => $orgId]);

        $pdo->prepare('UPDATE match_innings SET max_legal_balls = :mlb, target_runs = :tgt WHERE match_id = :mid AND innings_number = 2 AND is_super_over = 0 AND organization_id = :org_id')
            ->execute([':mlb' => $revOvers * max(1, (int) ($match['balls_per_over'] ?? 6)), ':tgt' => $target, ':mid' => (int) $match['id'], ':org_id' => $orgId]);

        Session::flash('success', "DLS target applied to live match! ({$note})");
        return Response::redirect('/scoring/' . urlencode($uuid));
    }

    /* ===================== 4. SPONSOR LOGO IMAGE UPLOAD ===================== */

    public function uploadSponsorLogo(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $orgId = $this->orgId();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM tournament_sponsors WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $sid = (int) ($stmt->fetchColumn() ?: 0);
        if ($sid <= 0) {
            Session::flash('error', 'Sponsor not found.');
            return Response::redirect('/finances');
        }

        $res = MediaUploadHelper::uploadImage($orgId, $this->userId(), is_array($_FILES['logo'] ?? null) ? $_FILES['logo'] : [], 'sponsors', 'sponsor_logo', 'sponsor');
        if (!$res['ok']) {
            Session::flash('error', $res['message']);
            return Response::redirect('/finances');
        }

        $pdo->prepare('UPDATE tournament_sponsors SET logo_path = :path WHERE id = :id AND organization_id = :org_id')
            ->execute([':path' => (string) $res['public_path'], ':id' => $sid, ':org_id' => $orgId]);
        Session::flash('success', 'Sponsor logo uploaded!');
        return Response::redirect('/finances');
    }
}
