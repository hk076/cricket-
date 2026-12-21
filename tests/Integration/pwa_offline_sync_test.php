<?php

declare(strict_types=1);

/**
 * Phase 11 Live MySQL Integration Test — PWA Offline Sync, Idempotency,
 * Conflict Handling & Web Push Subscription Persistence.
 *
 * Usage: php tests/Integration/pwa_offline_sync_test.php
 * Uses an auto-rollback PDO transaction so zero test artifacts persist.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\MatchService;
use App\Services\PlayerService;
use App\Services\PushNotificationService;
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
$push = new PushNotificationService();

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

$makeUuid = static function (): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
};

$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(4));

    // Seed Org + two independent scorers
    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P11 Org {$suffix}", ':s' => "p11-org-{$suffix}"]);
    $orgId = (int) $pdo->lastInsertId();

    $createUser = static function (string $name, string $email) use ($pdo, $makeUuid): int {
        $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:u, :n, :e, :p, \'active\')')
            ->execute([':u' => $makeUuid(), ':n' => $name, ':e' => $email, ':p' => password_hash('Secret#1234', PASSWORD_DEFAULT)]);
        return (int) $pdo->lastInsertId();
    };
    $scorerA = $createUser('Primary Scorer', "p11-a-{$suffix}@example.test");
    $scorerB = $createUser('Second Scorer', "p11-b-{$suffix}@example.test");

    // Seed tournament, venue, teams, players, match, toss, innings 1
    $tRes = $tournaments->create($orgId, [
        'name'                => "P11 Cup {$suffix}",
        'format'              => 'league',
        'overs_per_innings'   => 2,
        'balls_per_over'      => 6,
        'max_teams'           => 4,
        'wide_runs'           => 1,
        'no_ball_runs'        => 1,
        'free_hit_on_no_ball' => 1,
    ], $scorerA);
    $tournUuid = (string) ($tRes['tournament']['uuid'] ?? '');

    $vRes = $venues->create($orgId, ['name' => "PWA Ground {$suffix}", 'city' => 'Runija'], $scorerA);
    $venueUuid = (string) ($vRes['venue']['uuid'] ?? '');

    $teamARes = $teams->create($orgId, ['name' => "PWA Alpha {$suffix}", 'short_name' => 'PWA', 'primary_color' => '#0B1F4D'], $scorerA);
    $teamBRes = $teams->create($orgId, ['name' => "PWA Beta {$suffix}", 'short_name' => 'PWB', 'primary_color' => '#FF7A00'], $scorerA);
    $teamAUuid = (string) ($teamARes['team']['uuid'] ?? '');
    $teamBUuid = (string) ($teamBRes['team']['uuid'] ?? '');
    $teams->registerInTournament($orgId, $teamAUuid, $tournUuid, $scorerA);
    $teams->registerInTournament($orgId, $teamBUuid, $tournUuid, $scorerA);

    $pA = [];
    $pB = [];
    for ($i = 1; $i <= 3; $i++) {
        $rA = $players->create($orgId, ['full_name' => "Alpha {$i} {$suffix}", 'player_role' => 'batter'], $scorerA);
        $pA[] = (int) ($rA['player']['id'] ?? 0);
        $rB = $players->create($orgId, ['full_name' => "Beta {$i} {$suffix}", 'player_role' => 'bowler'], $scorerA);
        $pB[] = (int) ($rB['player']['id'] ?? 0);
    }

    $mRes = $matches->create($orgId, [
        'tournament_uuid'   => $tournUuid,
        'team_a_uuid'       => $teamAUuid,
        'team_b_uuid'       => $teamBUuid,
        'venue_uuid'        => $venueUuid,
        'scheduled_at'      => '2026-09-01T14:00',
        'overs_per_innings' => 2,
    ], $scorerA);
    $matchUuid = (string) ($mRes['match']['uuid'] ?? '');
    $matches->saveTossSetup($orgId, $matchUuid, $teamAUuid, 'bat', $scorerA);

    $initState = $scoring->getLiveMatchState($orgId, $matchUuid);
    $inn1Uuid = (string) ($initState['innings_list'][0]['uuid'] ?? '');
    $start = $scoring->startInnings($orgId, $matchUuid, [
        'innings_uuid'          => $inn1Uuid,
        'striker_player_id'     => $pA[0],
        'non_striker_player_id' => $pA[1],
        'bowler_player_id'      => $pB[0],
    ], $scorerA);
    $check($start['ok'] && ($start['state_version'] ?? 0) === 1, 'Innings 1 started at state_version = 1');

    // -----------------------------------------------------------------------
    // 1. Out-of-order offline batch sorted & applied strictly 1 -> 2 -> 3
    // -----------------------------------------------------------------------
    $evt1 = 'evt_p11_1_' . $suffix;
    $evt2 = 'evt_p11_2_' . $suffix;
    $evt3 = 'evt_p11_3_' . $suffix;

    $batch = [
        ['event_uuid' => $evt3, 'client_seq' => 3, 'created_at_ms' => 1003, 'expected_state_version' => 1, 'extra_type' => 'none', 'runs_batter' => 4, 'is_boundary' => 1],
        ['event_uuid' => $evt1, 'client_seq' => 1, 'created_at_ms' => 1001, 'expected_state_version' => 1, 'extra_type' => 'none', 'runs_batter' => 1, 'is_boundary' => 0],
        ['event_uuid' => $evt2, 'client_seq' => 2, 'created_at_ms' => 1002, 'expected_state_version' => 1, 'extra_type' => 'none', 'runs_batter' => 6, 'is_boundary' => 1],
    ];
    $sync1 = $scoring->syncOfflineBatch($orgId, $matchUuid, $inn1Uuid, $batch, $scorerA);
    $check($sync1['ok'] === true, 'Out-of-order offline batch synced cleanly');
    $check($sync1['synced_event_uuids'] === [$evt1, $evt2, $evt3], 'Offline events applied strictly in client_seq order 1->2->3');
    $check($sync1['duplicate_event_uuids'] === [], 'First sync has zero duplicate skips');

    $after1 = $scoring->getLiveMatchState($orgId, $matchUuid, $inn1Uuid);
    $totalRuns1 = (int) ($after1['innings_state']['total_runs'] ?? -1);
    $legalBalls1 = (int) ($after1['innings_state']['legal_balls'] ?? -1);
    $verAfter1 = (int) ($after1['innings_state']['state_version'] ?? 0);
    $check($totalRuns1 === 11 && $legalBalls1 === 3, 'Total runs (1+6+4=11) and legal balls (3) exact after sync');

    // -----------------------------------------------------------------------
    // 2. Duplicate Replay Prevention (Idempotency)
    // -----------------------------------------------------------------------
    $syncDup = $scoring->syncOfflineBatch($orgId, $matchUuid, $inn1Uuid, $batch, $scorerA);
    $check($syncDup['ok'] === true, 'Replayed offline batch succeeds idempotently');
    $check(count($syncDup['duplicate_event_uuids']) === 3, 'All 3 replayed events skipped as duplicates');
    $check($syncDup['synced_event_uuids'] === [], 'Zero duplicate inserts performed');

    $afterDup = $scoring->getLiveMatchState($orgId, $matchUuid, $inn1Uuid);
    $check((int) ($afterDup['innings_state']['total_runs'] ?? -1) === 11, 'Runs remain 11 after duplicate replay');

    // -----------------------------------------------------------------------
    // 3. Stale state_version Conflict Halts Immediately (No Silent Merge)
    // -----------------------------------------------------------------------
    $evtStale1 = 'evt_p11_stale1_' . $suffix;
    $evtStale2 = 'evt_p11_stale2_' . $suffix;
    $staleBatch = [
        ['event_uuid' => $evtStale1, 'client_seq' => 10, 'created_at_ms' => 2001, 'expected_state_version' => 1, 'extra_type' => 'none', 'runs_batter' => 2],
        ['event_uuid' => $evtStale2, 'client_seq' => 11, 'created_at_ms' => 2002, 'expected_state_version' => 1, 'extra_type' => 'none', 'runs_batter' => 4],
    ];
    $syncStale = $scoring->syncOfflineBatch($orgId, $matchUuid, $inn1Uuid, $staleBatch, $scorerA);
    $check($syncStale['ok'] === false && (int) $syncStale['status_code'] === 409, 'Stale state_version rejected with HTTP 409');
    $check($syncStale['halted_on_conflict'] === true && $syncStale['failed_event_uuid'] === $evtStale1, 'Sync halts immediately on first conflicting event');

    $afterStale = $scoring->getLiveMatchState($orgId, $matchUuid, $inn1Uuid);
    $check((int) ($afterStale['innings_state']['total_runs'] ?? -1) === 11, 'Zero stale runs silently merged');

    // 3b. Missing expected_state_version rejected with HTTP 422
    $syncMissingVer = $scoring->syncOfflineBatch($orgId, $matchUuid, $inn1Uuid, [
        ['event_uuid' => 'evt_p11_nover_' . $suffix, 'client_seq' => 12, 'created_at_ms' => 2003, 'extra_type' => 'none', 'runs_batter' => 1],
    ], $scorerA);
    $check($syncMissingVer['ok'] === false && (int) $syncMissingVer['status_code'] === 422, 'Missing expected_state_version rejected with HTTP 422');

    // -----------------------------------------------------------------------
    // 4. Independent Second Scorer Lock Conflict (No Silent Merge)
    // -----------------------------------------------------------------------
    $evtOther = 'evt_p11_other_' . $suffix;
    $otherBatch = [
        ['event_uuid' => $evtOther, 'client_seq' => 1, 'created_at_ms' => 3001, 'expected_state_version' => $verAfter1, 'extra_type' => 'none', 'runs_batter' => 1],
    ];
    $syncOther = $scoring->syncOfflineBatch($orgId, $matchUuid, $inn1Uuid, $otherBatch, $scorerB);
    $check($syncOther['ok'] === false && (int) $syncOther['status_code'] === 409, 'Second scorer offline batch blocked with HTTP 409');
    $check($syncOther['halted_on_conflict'] === true, 'Controller lock conflict sets halted_on_conflict = true');

    // -----------------------------------------------------------------------
    // 5. Push Subscription Persistence & Unsubscribe (Reusing Migration 002)
    // -----------------------------------------------------------------------
    $endpoint = 'https://fcm.googleapis.com/fcm/send/p11-test-' . $suffix;
    $sub1 = $push->subscribe($scorerA, $orgId, [
        'endpoint'     => $endpoint,
        'keys'         => ['p256dh' => 'TestP256dhKey', 'auth' => 'TestAuthToken'],
        'device_label' => 'Test Device',
    ]);
    $check($sub1['ok'] === true, 'Push subscription stored in push_subscriptions table');

    $sub2 = $push->subscribe($scorerA, $orgId, [
        'endpoint'     => $endpoint,
        'keys'         => ['p256dh' => 'UpdatedP256dhKey', 'auth' => 'UpdatedAuthToken'],
        'device_label' => 'Test Device Renamed',
    ]);
    $check($sub2['ok'] === true, 'Re-subscribing same endpoint updates idempotently');
    $statusOn = $push->statusForUser($scorerA);
    $check($statusOn['active_devices'] === 1, 'Active device count stays 1 after idempotent re-subscribe');

    $unsub = $push->unsubscribe($scorerA, $endpoint);
    $check($unsub['ok'] === true, 'Unsubscribe deactivates endpoint');
    $statusOff = $push->statusForUser($scorerA);
    $check($statusOff['active_devices'] === 0, 'Active device count drops to 0 after unsubscribe');
} finally {
    $pdo->rollBack();
}

echo "\nPhase 11 Integration Results: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
