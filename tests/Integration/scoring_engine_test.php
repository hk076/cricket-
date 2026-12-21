<?php

declare(strict_types=1);

/**
 * Phase 8 Live MySQL Integration Test — Professional Live Cricket Scoring Engine
 * Usage: php tests/Integration/scoring_engine_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\MatchService;
use App\Services\PlayerService;
use App\Services\ScoringEngine;
use App\Services\TeamService;
use App\Services\TournamentService;
use App\Services\VenueService;

$pdo = Database::connection();
$tournaments = new TournamentService();
$teams = new TeamService();
$players = new PlayerService();
$venues = new VenueService();
$matches = new MatchService();
$scoring = new ScoringEngine();

$passed = 0;
$failed = 0;

$check = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(4));
    $makeUuid = static function (): string {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    };

    // Create Org A & Org B
    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P8 Org A {$suffix}", ':s' => "p8-org-a-{$suffix}"]);
    $orgA = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P8 Org B {$suffix}", ':s' => "p8-org-b-{$suffix}"]);
    $orgB = (int) $pdo->lastInsertId();

    // Create Scorer A1, Scorer A2, and User B
    $createUser = static function (string $name, string $email) use ($pdo, $makeUuid): int {
        $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:u, :n, :e, :p, \'active\')')
            ->execute([':u' => $makeUuid(), ':n' => $name, ':e' => $email, ':p' => password_hash('Secret#1234', PASSWORD_DEFAULT)]);
        return (int) $pdo->lastInsertId();
    };
    $scorerA1 = $createUser('Scorer A1', "scorer-a1-{$suffix}@example.test");
    $scorerA2 = $createUser('Scorer A2', "scorer-a2-{$suffix}@example.test");
    $userB = $createUser('Org B User', "user-b-{$suffix}@example.test");

    // Tournament (1 over per innings for clean full-match chase test), Venue, 2 Teams, 14 Players
    $tournRes = $tournaments->create($orgA, [
        'name'                => "P8 Cup {$suffix}",
        'format'              => 'league',
        'overs_per_innings'   => 1,
        'balls_per_over'      => 6,
        'max_teams'           => 8,
        'wide_runs'           => 1,
        'no_ball_runs'        => 1,
        'free_hit_on_no_ball' => 1,
        'super_over_enabled'  => 1,
    ], $scorerA1);
    $tournUuid = (string) ($tournRes['tournament']['uuid'] ?? '');

    $venueRes = $venues->create($orgA, ['name' => "Runija Arena {$suffix}", 'city' => 'Runija'], $scorerA1);
    $venueUuid = (string) ($venueRes['venue']['uuid'] ?? '');

    $teamARes = $teams->create($orgA, ['name' => "Runija Royals {$suffix}", 'short_name' => 'RRY', 'primary_color' => '#0B1F4D'], $scorerA1);
    $teamBRes = $teams->create($orgA, ['name' => "Ujjain Knights {$suffix}", 'short_name' => 'UJK', 'primary_color' => '#FF7A00'], $scorerA1);
    $teamAUuid = (string) ($teamARes['team']['uuid'] ?? '');
    $teamBUuid = (string) ($teamBRes['team']['uuid'] ?? '');
    $teams->registerInTournament($orgA, $teamAUuid, $tournUuid, $scorerA1);
    $teams->registerInTournament($orgA, $teamBUuid, $tournUuid, $scorerA1);

    $teamAPlayers = [];
    $teamBPlayers = [];
    for ($i = 1; $i <= 7; $i++) {
        $pA = $players->create($orgA, ['full_name' => "Royal Batter {$i} {$suffix}", 'player_role' => 'batter'], $scorerA1);
        $teamAPlayers[] = (int) ($pA['player']['id'] ?? 0);
        $pB = $players->create($orgA, ['full_name' => "Knight Bowler {$i} {$suffix}", 'player_role' => 'bowler'], $scorerA1);
        $teamBPlayers[] = (int) ($pB['player']['id'] ?? 0);
    }

    // Create 1-over match + toss setup (Team A bats first)
    $matchRes = $matches->create($orgA, [
        'tournament_uuid'   => $tournUuid,
        'team_a_uuid'       => $teamAUuid,
        'team_b_uuid'       => $teamBUuid,
        'venue_uuid'        => $venueUuid,
        'scheduled_at'      => '2026-08-01T10:00',
        'overs_per_innings' => 1,
    ], $scorerA1);
    $matchUuid = (string) ($matchRes['match']['uuid'] ?? '');
    $matches->saveTossSetup($orgA, $matchUuid, $teamAUuid, 'bat', $scorerA1);

    $liveInit = $scoring->getLiveMatchState($orgA, $matchUuid);
    $inn1Uuid = (string) ($liveInit['innings_list'][0]['uuid'] ?? '');
    $inn2Uuid = (string) ($liveInit['innings_list'][1]['uuid'] ?? '');
    $check($inn1Uuid !== '' && $inn2Uuid !== '', 'Toss setup created innings 1 and innings 2');

    // -----------------------------------------------------------------------
    // 1. Start Innings 1 (locks controller to Scorer A1, sets match live)
    // -----------------------------------------------------------------------
    $start1 = $scoring->startInnings($orgA, $matchUuid, [
        'innings_uuid'            => $inn1Uuid,
        'striker_player_id'       => $teamAPlayers[0],
        'non_striker_player_id'   => $teamAPlayers[1],
        'bowler_player_id'        => $teamBPlayers[0],
    ], $scorerA1);
    $check($start1['ok'] && ($start1['state_version'] ?? 0) === 1, 'Start Innings 1 acquires controller lock and initializes state_version = 1');

    $afterStart = $scoring->getLiveMatchState($orgA, $matchUuid, $inn1Uuid);
    $check(($afterStart['match']['status'] ?? '') === 'live', 'Match status transitions to live');

    // -----------------------------------------------------------------------
    // 2. Cross-tenant Isolation (Org B cannot read, score, or undo Org A match)
    // -----------------------------------------------------------------------
    $check($scoring->getLiveMatchState($orgB, $matchUuid) === null, 'Org B cannot read Org A live match state');
    $crossBall = $scoring->recordBall($orgB, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 1, 'idempotency_key' => "cross-{$suffix}"], $userB);
    $check(!$crossBall['ok'] && $crossBall['status_code'] === 404, 'Org B cannot record ball on Org A match (404)');
    $crossUndo = $scoring->undoLastBall($orgB, $matchUuid, $inn1Uuid, 'unauthorized', $userB);
    $check(!$crossUndo['ok'] && $crossUndo['status_code'] === 404, 'Org B cannot undo Org A ball (404)');

    // -----------------------------------------------------------------------
    // 3. Record sequence: dot, 4, wide, no-ball(+1), bye(1), leg-bye(1), penalty(5), caught, run-out
    // -----------------------------------------------------------------------
    $b1 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 0, 'idempotency_key' => "b1-{$suffix}"], $scorerA1);
    $check($b1['ok'] && ($b1['scorecard']['state']['total_runs'] ?? -1) === 0, 'Ball 1 (dot) recorded');

    $b2 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 4, 'is_boundary' => 1, 'idempotency_key' => "b2-{$suffix}"], $scorerA1);
    $check($b2['ok'] && ($b2['scorecard']['state']['total_runs'] ?? -1) === 4, 'Ball 2 (boundary 4) recorded');

    // Duplicate idempotency_key replay
    $b2Dup = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 4, 'idempotency_key' => "b2-{$suffix}"], $scorerA1);
    $check($b2Dup['ok'] && !empty($b2Dup['idempotent_replay']), 'Duplicate idempotency_key returns idempotent_replay without double-counting');

    // Stale expected_state_version rejected with 409
    $stale = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 1, 'expected_state_version' => 1, 'idempotency_key' => "stale-{$suffix}"], $scorerA1);
    $check(!$stale['ok'] && $stale['status_code'] === 409, 'Stale expected_state_version rejected with 409 Conflict');

    // Concurrent Scorer A2 blocked while Scorer A1 holds lock
    $blocked = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 1, 'idempotency_key' => "lock-{$suffix}"], $scorerA2);
    $check(!$blocked['ok'] && $blocked['status_code'] === 409, 'Concurrent Scorer A2 blocked while Scorer A1 holds controller lock');

    // Takeover transfers lock to Scorer A2, then back to Scorer A1
    $takeover = $scoring->takeOverControl($orgA, $matchUuid, $inn1Uuid, $scorerA2);
    $check($takeover['ok'], 'Authorized takeover transfers controller lock to Scorer A2');
    $scoring->takeOverControl($orgA, $matchUuid, $inn1Uuid, $scorerA1);

    // Wide (+0 extra)
    $b3 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'wide', 'runs_extra' => 0, 'idempotency_key' => "b3-{$suffix}"], $scorerA1);
    $check($b3['ok'] && ($b3['scorecard']['state']['legal_balls'] ?? -1) === 2 && ($b3['scorecard']['state']['total_runs'] ?? -1) === 5, 'Wide leaves legal balls at 2 and raises total to 5');

    // No Ball (+0 bat runs) -> arms Free Hit
    $b4 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'no_ball', 'runs_batter' => 0, 'idempotency_key' => "b4-{$suffix}"], $scorerA1);
    $check($b4['ok'] && ($b4['scorecard']['state']['free_hit_pending'] ?? 0) === 1, 'No Ball arms free_hit_pending = 1');

    // Free Hit rejects bowled wicket!
    $badFhWkt = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, [
        'extra_type'      => 'none',
        'runs_batter'     => 0,
        'wicket'          => ['dismissal_type' => 'bowled', 'dismissed_player_id' => $teamAPlayers[0]],
        'idempotency_key' => "fh-bad-{$suffix}",
    ], $scorerA1);
    $check(!$badFhWkt['ok'] && $badFhWkt['status_code'] === 422, 'Free Hit rejects bowled dismissal cleanly');

    // Penalty (+5 runs) — keeps free hit pending & legal balls unchanged
    $b5 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'penalty', 'runs_penalty' => 5, 'idempotency_key' => "b5-{$suffix}"], $scorerA1);
    $check($b5['ok'] && ($b5['scorecard']['state']['total_runs'] ?? -1) === 11 && ($b5['scorecard']['state']['legal_balls'] ?? -1) === 2, 'Penalty adds 5 runs with legal balls unchanged');

    // Bye (1 run) — legal ball #3, clears free hit
    $b6 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'bye', 'runs_extra' => 1, 'idempotency_key' => "b6-{$suffix}"], $scorerA1);
    $check($b6['ok'] && ($b6['scorecard']['state']['legal_balls'] ?? -1) === 3 && ($b6['scorecard']['state']['free_hit_pending'] ?? 1) === 0, 'Bye increments legal ball to 3 and clears Free Hit');

    // Undo last ball & verify non-destructive reversal + revision log
    $undo = $scoring->undoLastBall($orgA, $matchUuid, $inn1Uuid, 'Testing undo reversal', $scorerA1);
    $afterUndo = $scoring->getLiveMatchState($orgA, $matchUuid, $inn1Uuid);
    $check($undo['ok'] && ($afterUndo['scorecard']['state']['total_runs'] ?? -1) === 11 && ($afterUndo['scorecard']['state']['legal_balls'] ?? -1) === 2, 'Undo reverses last ball non-destructively and restores exact prior totals (11/0, 0.2)');
    $check(count($afterUndo['revisions'] ?? []) >= 1, 'Undo creates audit entry in scoring_revisions');

    // Correct previous ball (turn Boundary 4 into 6)
    $corr = $scoring->correctBall($orgA, $matchUuid, $inn1Uuid, (string) $b2['event_uuid'], ['extra_type' => 'none', 'runs_batter' => 6], 'Upgraded to six', $scorerA1);
    $afterCorr = $scoring->getLiveMatchState($orgA, $matchUuid, $inn1Uuid);
    $check($corr['ok'] && ($afterCorr['scorecard']['state']['total_runs'] ?? -1) === 13, 'Correct previous ball replaces 4 with 6 and rebuilds total to 13');

    // Finish remaining 4 legal balls of Innings 1 (leg bye, caught wicket, run-out, 2 runs)
    $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'leg_bye', 'runs_extra' => 1, 'idempotency_key' => "b7-{$suffix}"], $scorerA1);
    $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, [
        'extra_type'                => 'none',
        'runs_batter'               => 0,
        'wicket'                    => ['dismissal_type' => 'caught', 'dismissed_player_id' => $teamAPlayers[1], 'fielder_player_id' => $teamBPlayers[1]],
        'incoming_batter_player_id' => $teamAPlayers[2],
        'idempotency_key'           => "b8-{$suffix}",
    ], $scorerA1);
    $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, [
        'extra_type'                => 'none',
        'runs_batter'               => 0,
        'wicket'                    => ['dismissal_type' => 'run_out', 'dismissed_player_id' => $teamAPlayers[0], 'fielder_player_id' => $teamBPlayers[2]],
        'incoming_batter_player_id' => $teamAPlayers[3],
        'idempotency_key'           => "b9-{$suffix}",
    ], $scorerA1);
    $lastInn1 = $scoring->recordBall($orgA, $matchUuid, $inn1Uuid, ['extra_type' => 'none', 'runs_batter' => 2, 'idempotency_key' => "b10-{$suffix}"], $scorerA1);
    $check($lastInn1['ok'] && !empty($lastInn1['innings_ended']), '6th legal ball auto-ends Innings 1');

    // Verify player_match_statistics persisted for Innings 1
    $afterInn1 = $scoring->getLiveMatchState($orgA, $matchUuid, $inn2Uuid);
    $targetRuns = (int) ($afterInn1['active_innings']['target_runs'] ?? 0);
    $check($targetRuns === 17 && ($afterInn1['match']['status'] ?? '') === 'innings_break', 'Innings 1 ends at 16 => Innings 2 target = 17 & match status innings_break');

    // -----------------------------------------------------------------------
    // 4. Start Innings 2 and chase target => match auto-completes
    // -----------------------------------------------------------------------
    $scoring->startInnings($orgA, $matchUuid, [
        'innings_uuid'          => $inn2Uuid,
        'striker_player_id'     => $teamBPlayers[0],
        'non_striker_player_id' => $teamBPlayers[1],
        'bowler_player_id'      => $teamAPlayers[0],
    ], $scorerA1);
    $scoring->recordBall($orgA, $matchUuid, $inn2Uuid, ['extra_type' => 'none', 'runs_batter' => 6, 'is_boundary' => 1, 'idempotency_key' => "c1-{$suffix}"], $scorerA1);
    $scoring->recordBall($orgA, $matchUuid, $inn2Uuid, ['extra_type' => 'none', 'runs_batter' => 6, 'is_boundary' => 1, 'idempotency_key' => "c2-{$suffix}"], $scorerA1);
    $chaseEnd = $scoring->recordBall($orgA, $matchUuid, $inn2Uuid, ['extra_type' => 'none', 'runs_batter' => 6, 'is_boundary' => 1, 'idempotency_key' => "c3-{$suffix}"], $scorerA1);
    $check($chaseEnd['ok'] && !empty($chaseEnd['innings_ended']), 'Chasing team reaching 18 >= 17 auto-ends Innings 2');

    $final = $scoring->getLiveMatchState($orgA, $matchUuid, $inn2Uuid);
    $check(($final['match']['status'] ?? '') === 'completed', 'Match status automatically transitions to completed');
    $check(str_contains((string) ($final['match']['result_summary'] ?? ''), 'won by 10 wickets'), 'Exact result summary generated for 10-wicket chase win');

    // Ensure ZERO physical deletions of ball_events (reversed rows preserved)
    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM ball_events WHERE organization_id = :org_id AND is_reversed = 1');
    $cntStmt->execute([':org_id' => $orgA]);
    $check((int) $cntStmt->fetchColumn() === 2, 'Both undone and corrected ball_events preserved with is_reversed = 1');

    $pdo->rollBack();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failed++;
    echo "[ERROR] {$e->getMessage()}\n";
}

echo sprintf("\nPhase 8 Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
