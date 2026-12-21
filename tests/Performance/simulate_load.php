<?php

declare(strict_types=1);

/**
 * Phase 13 — Reproducible Staging Performance & Concurrency Simulation Script
 *
 * Usage (run ONLY against a staging/test MySQL database — auto-rolls back):
 *   php tests/Performance/simulate_load.php
 *
 * Measures actual observed timings for:
 *  1. 10 simultaneous live matches (ball-by-ball writes)
 *  2. Multiple scorers contesting the same match (verifies 409 lock protection)
 *  3. Concurrent/repeated public live match reads (cold vs PublicCache hit)
 *  4. Match scorecard reconstruction over 240 deliveries (40 overs)
 *
 * NEVER claim a visitor capacity without recording real output from your target host.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\MatchService;
use App\Services\PlayerService;
use App\Services\PublicCache;
use App\Services\PublicCricketService;
use App\Services\Scoring\ScorecardRebuilder;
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
$cacheDir = sys_get_temp_dir() . '/hk_perf_' . bin2hex(random_bytes(4));
$cache = new PublicCache($cacheDir);
$publicService = new PublicCricketService(cache: $cache);

$makeUuid = static function (): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
};

$statsMs = static function (array $samples): string {
    if ($samples === []) {
        return 'n/a';
    }
    sort($samples);
    $n = count($samples);
    $avg = array_sum($samples) / $n;
    $p95 = $samples[(int) min($n - 1, floor($n * 0.95))];
    $max = $samples[$n - 1];
    return sprintf('n=%d avg=%.2fms p95=%.2fms max=%.2fms', $n, $avg, $p95, $max);
};

$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "Perf Org {$suffix}", ':s' => "perf-org-{$suffix}"]);
    $orgId = (int) $pdo->lastInsertId();

    $createUser = static function (string $name, string $email) use ($pdo, $makeUuid): int {
        $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:u, :n, :e, :p, \'active\')')
            ->execute([':u' => $makeUuid(), ':n' => $name, ':e' => $email, ':p' => password_hash('Secret#1234', PASSWORD_DEFAULT)]);
        return (int) $pdo->lastInsertId();
    };
    $scorer1 = $createUser('Perf Scorer 1', "perf-s1-{$suffix}@example.test");
    $scorer2 = $createUser('Perf Scorer 2', "perf-s2-{$suffix}@example.test");

    $tRes = $tournaments->create($orgId, [
        'name' => "Perf Cup {$suffix}", 'format' => 'league',
        'overs_per_innings' => 20, 'balls_per_over' => 6, 'max_teams' => 24,
    ], $scorer1);
    $tournUuid = (string) $tRes['tournament']['uuid'];
    $tournaments->publish($orgId, $tournUuid, $scorer1, 'live');

    $vRes = $venues->create($orgId, ['name' => "Perf Arena {$suffix}", 'city' => 'Runija'], $scorer1);
    $venueUuid = (string) $vRes['venue']['uuid'];

    $liveMatches = [];
    for ($m = 1; $m <= 10; $m++) {
        $tA = $teams->create($orgId, ['name' => "Perf Team A{$m} {$suffix}", 'short_name' => "A{$m}"], $scorer1);
        $tB = $teams->create($orgId, ['name' => "Perf Team B{$m} {$suffix}", 'short_name' => "B{$m}"], $scorer1);
        $tAU = (string) $tA['team']['uuid'];
        $tBU = (string) $tB['team']['uuid'];
        $teams->registerInTournament($orgId, $tAU, $tournUuid, $scorer1);
        $teams->registerInTournament($orgId, $tBU, $tournUuid, $scorer1);

        $pA1 = (int) $players->create($orgId, ['full_name' => "Bat A{$m}-1 {$suffix}", 'player_role' => 'batter'], $scorer1)['player']['id'];
        $pA2 = (int) $players->create($orgId, ['full_name' => "Bat A{$m}-2 {$suffix}", 'player_role' => 'batter'], $scorer1)['player']['id'];
        $pB1 = (int) $players->create($orgId, ['full_name' => "Bowl B{$m}-1 {$suffix}", 'player_role' => 'bowler'], $scorer1)['player']['id'];

        $matchUuid = (string) $matches->create($orgId, [
            'tournament_uuid' => $tournUuid, 'team_a_uuid' => $tAU, 'team_b_uuid' => $tBU,
            'venue_uuid' => $venueUuid, 'scheduled_at' => '2026-10-01T10:00', 'overs_per_innings' => 20,
        ], $scorer1)['match']['uuid'];
        $matches->saveTossSetup($orgId, $matchUuid, $tAU, 'bat', $scorer1);
        $inn1Uuid = (string) $scoring->getLiveMatchState($orgId, $matchUuid)['innings_list'][0]['uuid'];
        $scoring->startInnings($orgId, $matchUuid, [
            'innings_uuid' => $inn1Uuid, 'striker_player_id' => $pA1,
            'non_striker_player_id' => $pA2, 'bowler_player_id' => $pB1,
        ], $scorer1);
        $liveMatches[] = ['match_uuid' => $matchUuid, 'innings_uuid' => $inn1Uuid];
    }

    // 1. 10 simultaneous live matches (6 balls each = 60 transactional writes)
    $writeSamples = [];
    for ($ball = 1; $ball <= 6; $ball++) {
        foreach ($liveMatches as $idx => $lm) {
            $t0 = hrtime(true);
            $res = $scoring->recordBall($orgId, $lm['match_uuid'], $lm['innings_uuid'], [
                'idempotency_key' => "perf_{$suffix}_{$idx}_{$ball}",
                'extra_type'      => 'none',
                'runs_batter'     => ($ball % 4 === 0) ? 4 : 1,
                'is_boundary'     => ($ball % 4 === 0) ? 1 : 0,
            ], $scorer1);
            $writeSamples[] = (hrtime(true) - $t0) / 1e6;
            if (empty($res['ok'])) {
                throw new RuntimeException("Unexpected write failure on match {$idx} ball {$ball}: " . ($res['message'] ?? ''));
            }
        }
    }
    echo "[BENCH 1] 10 live matches x 6 balls (60 tx writes): " . $statsMs($writeSamples) . "\n";

    // 2. Multiple scorers contesting the same match (expect 409 rejection, zero overwrites)
    $conflicts = 0;
    for ($i = 1; $i <= 5; $i++) {
        $cRes = $scoring->recordBall($orgId, $liveMatches[0]['match_uuid'], $liveMatches[0]['innings_uuid'], [
            'idempotency_key' => "perf_conflict_{$suffix}_{$i}",
            'extra_type' => 'none',
            'runs_batter' => 6,
        ], $scorer2);
        if (($cRes['status_code'] ?? 0) === 409) {
            $conflicts++;
        }
    }
    echo "[BENCH 2] Multi-scorer contention protection: {$conflicts}/5 conflicting writes safely rejected (409)\n";

    // 3. Repeated public match center polling (cold DB read vs warm PublicCache)
    $coldT0 = hrtime(true);
    $publicService->getLiveMatchCenter($liveMatches[0]['match_uuid'], true);
    $coldMs = (hrtime(true) - $coldT0) / 1e6;

    $warmSamples = [];
    for ($r = 1; $r <= 100; $r++) {
        $t0 = hrtime(true);
        $publicService->getLiveMatchCenter($liveMatches[0]['match_uuid'], true);
        $warmSamples[] = (hrtime(true) - $t0) / 1e6;
    }
    echo sprintf("[BENCH 3] Public match center: cold=%.2fms | warm cache %s\n", $coldMs, $statsMs($warmSamples));

    // 4. Repeated live list endpoint reads (10 live matches)
    $listColdT0 = hrtime(true);
    $publicService->getLiveMatches();
    $listColdMs = (hrtime(true) - $listColdT0) / 1e6;

    $listWarm = [];
    for ($r = 1; $r <= 100; $r++) {
        $t0 = hrtime(true);
        $publicService->getLiveMatches();
        $listWarm[] = (hrtime(true) - $t0) / 1e6;
    }
    echo sprintf("[BENCH 4] Public live feed (10 matches): cold=%.2fms | warm cache %s\n", $listColdMs, $statsMs($listWarm));

    // 5. Pure ScorecardRebuilder benchmark over 240 deliveries (40 overs)
    $syntheticEvents = [];
    for ($seq = 1; $seq <= 240; $seq++) {
        $syntheticEvents[] = [
            'event_seq' => $seq,
            'striker_player_id' => 1 + ($seq % 5),
            'non_striker_player_id' => 6,
            'bowler_player_id' => 10 + (int) floor(($seq - 1) / 6) % 5,
            'extra_type' => 'none',
            'runs_batter' => $seq % 6 === 0 ? 4 : ($seq % 3 === 0 ? 1 : 0),
            'runs_extra' => 0,
            'runs_penalty' => 0,
            'total_runs' => $seq % 6 === 0 ? 4 : ($seq % 3 === 0 ? 1 : 0),
            'is_legal_ball' => 1,
            'is_boundary' => $seq % 6 === 0 ? 1 : 0,
            'is_free_hit_ball' => 0,
            'grants_next_free_hit' => 0,
            'is_reversed' => 0,
        ];
    }
    $rebuildSamples = [];
    for ($k = 1; $k <= 50; $k++) {
        $t0 = hrtime(true);
        ScorecardRebuilder::rebuild($syntheticEvents, [], 6);
        $rebuildSamples[] = (hrtime(true) - $t0) / 1e6;
    }
    echo "[BENCH 5] ScorecardRebuilder (240 balls / 40 overs): " . $statsMs($rebuildSamples) . "\n";
} finally {
    $pdo->rollBack();
    array_map('unlink', glob($cacheDir . '/*') ?: []);
    @rmdir($cacheDir);
}

echo "\nSimulation complete (DB changes rolled back). Use external HTTP tools (e.g., ab/wrk/k6) on staging before quoting concurrent visitor capacity.\n";
