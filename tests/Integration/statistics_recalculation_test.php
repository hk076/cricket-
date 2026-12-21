<?php

declare(strict_types=1);

/**
 * Phase 9 Live MySQL Integration Test — Scorecards, Points Table, NRR, Leaderboards & Awards
 * Usage: php tests/Integration/statistics_recalculation_test.php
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
use App\Services\StatisticsService;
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
$stats = new StatisticsService();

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

    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P9 Org A {$suffix}", ':s' => "p9-org-a-{$suffix}"]);
    $orgA = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P9 Org B {$suffix}", ':s' => "p9-org-b-{$suffix}"]);
    $orgB = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:u, :n, :e, :p, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => 'P9 Admin', ':e' => "p9-{$suffix}@example.test", ':p' => password_hash('Secret#1234', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    // Tournament with custom points (Win=3, Tie=1, NR=1)
    $tRes = $tournaments->create($orgA, [
        'name'                => "P9 Champions {$suffix}",
        'format'              => 'league',
        'overs_per_innings'   => 1,
        'balls_per_over'      => 6,
        'points_win'          => 3,
        'points_tie'          => 1,
        'points_no_result'    => 1,
        'max_teams'           => 8,
    ], $userId);
    $tUuid = (string) ($tRes['tournament']['uuid'] ?? '');

    $vRes = $venues->create($orgA, ['name' => "P9 Ground {$suffix}", 'city' => 'Runija'], $userId);
    $vUuid = (string) ($vRes['venue']['uuid'] ?? '');

    $tA = $teams->create($orgA, ['name' => "Alpha XI {$suffix}", 'short_name' => 'ALP', 'primary_color' => '#0B1F4D'], $userId);
    $tB = $teams->create($orgA, ['name' => "Beta CC {$suffix}", 'short_name' => 'BET', 'primary_color' => '#FF7A00'], $userId);
    $tC = $teams->create($orgA, ['name' => "Gamma Stars {$suffix}", 'short_name' => 'GAM', 'primary_color' => '#166534'], $userId);
    $tAUuid = (string) ($tA['team']['uuid'] ?? '');
    $tBUuid = (string) ($tB['team']['uuid'] ?? '');
    $tCUuid = (string) ($tC['team']['uuid'] ?? '');
    $teams->registerInTournament($orgA, $tAUuid, $tUuid, $userId);
    $teams->registerInTournament($orgA, $tBUuid, $tUuid, $userId);
    $teams->registerInTournament($orgA, $tCUuid, $tUuid, $userId);

    $pA = [];
    $pB = [];
    for ($i = 1; $i <= 3; $i++) {
        $rA = $players->create($orgA, ['full_name' => "Alpha P{$i} {$suffix}", 'player_role' => 'batter'], $userId);
        $pA[] = $rA['player'];
        $rB = $players->create($orgA, ['full_name' => "Beta P{$i} {$suffix}", 'player_role' => 'bowler'], $userId);
        $pB[] = $rB['player'];
    }

    // Match 1: Alpha scores 18 (1 over), Beta scores 12 (1 over) => Alpha wins
    $m1Res = $matches->create($orgA, [
        'tournament_uuid'   => $tUuid,
        'team_a_uuid'       => $tAUuid,
        'team_b_uuid'       => $tBUuid,
        'venue_uuid'        => $vUuid,
        'overs_per_innings' => 1,
    ], $userId);
    $m1Uuid = (string) ($m1Res['match']['uuid'] ?? '');
    $matches->saveTossSetup($orgA, $m1Uuid, $tAUuid, 'bat', $userId);
    $s1 = $scoring->getLiveMatchState($orgA, $m1Uuid);
    $i1 = (string) $s1['innings_list'][0]['uuid'];
    $i2 = (string) $s1['innings_list'][1]['uuid'];

    $scoring->startInnings($orgA, $m1Uuid, ['innings_uuid' => $i1, 'striker_player_id' => (int) $pA[0]['id'], 'non_striker_player_id' => (int) $pA[1]['id'], 'bowler_player_id' => (int) $pB[0]['id']], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 4, 'is_boundary' => 1, 'idempotency_key' => "m1-1-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'wide', 'runs_extra' => 0, 'idempotency_key' => "m1-2-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 6, 'is_boundary' => 1, 'idempotency_key' => "m1-3-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 0, 'wicket' => ['dismissal_type' => 'caught', 'dismissed_player_id' => (int) $pA[0]['id'], 'fielder_player_id' => (int) $pB[1]['id']], 'incoming_batter_player_id' => (int) $pA[2]['id'], 'idempotency_key' => "m1-4-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 4, 'is_boundary' => 1, 'idempotency_key' => "m1-5-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 1, 'idempotency_key' => "m1-6-{$suffix}"], $userId);
    $scoring->recordBall($orgA, $m1Uuid, $i1, ['extra_type' => 'none', 'runs_batter' => 2, 'idempotency_key' => "m1-7-{$suffix}"], $userId);

    $scoring->startInnings($orgA, $m1Uuid, ['innings_uuid' => $i2, 'striker_player_id' => (int) $pB[0]['id'], 'non_striker_player_id' => (int) $pB[1]['id'], 'bowler_player_id' => (int) $pA[0]['id']], $userId);
    for ($b = 1; $b <= 6; $b++) {
        $scoring->recordBall($orgA, $m1Uuid, $i2, ['extra_type' => 'none', 'runs_batter' => 2, 'idempotency_key' => "m1-c{$b}-{$suffix}"], $userId);
    }

    // Match 2: Beta vs Gamma marked No Result (abandoned)
    $m2Res = $matches->create($orgA, [
        'tournament_uuid'   => $tUuid,
        'team_a_uuid'       => $tBUuid,
        'team_b_uuid'       => $tCUuid,
        'venue_uuid'        => $vUuid,
        'overs_per_innings' => 1,
    ], $userId);
    $m2Uuid = (string) ($m2Res['match']['uuid'] ?? '');
    $matches->updateStatus($orgA, $m2Uuid, 'abandoned', 'Rain washout', $userId);

    // 1. Verified Match Scorecard checks
    $card = $stats->getMatchScorecard($orgA, $m1Uuid);
    $check($card !== null && ($card['verified_source'] ?? '') === 'ball_events', 'Scorecard source is verified ball_events');
    $check(($card['innings_cards'][0]['state']['total_runs'] ?? 0) === 18, 'Innings 1 batting total = 18');
    $check(($card['innings_cards'][0]['state']['wides'] ?? 0) === 1, 'Innings 1 extras wides = 1');
    $check(count($card['innings_cards'][0]['fall_of_wickets'] ?? []) === 1, 'Innings 1 Fall of Wickets recorded');
    $check(count($card['innings_cards'][0]['partnerships'] ?? []) === 2, 'Innings 1 has 2 partnerships');
    $check(count($card['innings_cards'][0]['over_summary'] ?? []) === 1, 'Innings 1 has 1 over summary');

    // 2. Administrative Recalculation consistency (run twice!)
    $recalc1 = $stats->recalculateTournament($orgA, $tUuid, $userId);
    $check($recalc1['ok'] && ($recalc1['summary']['standings_rows'] ?? 0) === 3, 'Recalculation persists 3 points_table rows');
    $pt1 = $stats->getPointsTable($orgA, $tUuid);
    $recalc2 = $stats->recalculateTournament($orgA, $tUuid, $userId);
    $pt2 = $stats->getPointsTable($orgA, $tUuid);
    $check($recalc2['ok'] && $pt1['standings'] === $pt2['standings'], 'Repeated recalculation yields identical standings and NRR');

    $alpha = $pt1['standings'][0];
    $check($alpha['team_name'] === "Alpha XI {$suffix}" && $alpha['points'] === 3.0 && $alpha['nrr'] === 6.0, 'Alpha leads with custom 3 pts & NRR +6.000 (18/1 - 12/1)');

    // 3. Leaderboards & Award Suggestions
    $tStats = $stats->getTournamentStatistics($orgA, $tUuid);
    $check(count($tStats['leaderboards']) === 10, 'All 10 tournament leaderboards generated');
    $check(!empty($tStats['leaderboards']['most_runs'][0]), 'Most Runs leaderboard populated from verified stats');
    $check(!empty($tStats['leaderboards']['most_wickets'][0]), 'Most Wickets leaderboard populated from verified stats');

    // 4. Awards CRUD + Cross-tenant isolation
    $aw = $stats->createAward($orgA, [
        'tournament_uuid' => $tUuid,
        'match_uuid'      => $m1Uuid,
        'player_uuid'     => (string) $pA[0]['uuid'],
        'award_type'      => 'player_of_match',
        'award_title'     => 'Player of the Match',
        'metric_value'    => '10 runs (3b)',
    ], $userId);
    $check($aw['ok'] && !empty($aw['award_uuid']), 'Award created and linked to match & player');

    $check($stats->getMatchScorecard($orgB, $m1Uuid) === null, 'Org B cannot access Org A scorecard');
    $crossRecalc = $stats->recalculateTournament($orgB, $tUuid, $userId);
    $check(!$crossRecalc['ok'] && $crossRecalc['status_code'] === 404, 'Org B cannot recalculate Org A tournament (404)');

    $del = $stats->deleteAward($orgA, (string) $aw['award_uuid'], $userId);
    $check($del['ok'], 'Award deleted cleanly');

    $pdo->rollBack();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failed++;
    echo "[ERROR] {$e->getMessage()}\n";
}

echo sprintf("\nPhase 9 Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
