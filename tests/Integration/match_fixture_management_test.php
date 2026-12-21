<?php

declare(strict_types=1);

/**
 * Phase 7 Live MySQL Integration Test — Match & Fixture Management
 * Usage: php tests/Integration/match_fixture_management_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\FixtureGenerator;
use App\Services\MatchService;
use App\Services\TeamService;
use App\Services\TournamentService;
use App\Services\VenueService;

$pdo = Database::connection();
$tournaments = new TournamentService();
$teams = new TeamService();
$venues = new VenueService();
$matches = new MatchService();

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

    // Create Org A & Org B + Users
    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P7 Org A {$suffix}", ':s' => "p7-org-a-{$suffix}"]);
    $orgA = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO organizations (uuid, name, slug, status) VALUES (:u, :n, :s, \'active\')')
        ->execute([':u' => $makeUuid(), ':n' => "P7 Org B {$suffix}", ':s' => "p7-org-b-{$suffix}"]);
    $orgB = (int) $pdo->lastInsertId();

    $userUuidA = $makeUuid();
    $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:u, :n, :e, :p, \'active\')')
        ->execute([':u' => $userUuidA, ':n' => 'Scorer A', ':e' => "scorer-{$suffix}@example.test", ':p' => password_hash('Secret#1234', PASSWORD_DEFAULT)]);
    $userA = (int) $pdo->lastInsertId();

    $roleStmt = $pdo->query("SELECT id FROM roles WHERE slug = 'scorer' LIMIT 1");
    $scorerRoleId = (int) ($roleStmt ? $roleStmt->fetchColumn() : 0);
    if ($scorerRoleId > 0) {
        $pdo->prepare('INSERT INTO organization_members (uuid, organization_id, user_id, role_id, status, joined_at) VALUES (:u, :o, :uid, :r, \'active\', UTC_TIMESTAMP())')
            ->execute([':u' => $makeUuid(), ':o' => $orgA, ':uid' => $userA, ':r' => $scorerRoleId]);
    }

    // Create Venue in Org A and Org B
    $venueARes = $venues->create($orgA, ['name' => "Runija Ground {$suffix}", 'city' => 'Runija'], $userA);
    $venueBRes = $venues->create($orgB, ['name' => "External Ground {$suffix}", 'city' => 'Other'], 0);
    $venueAUuid = (string) ($venueARes['venue']['uuid'] ?? '');
    $venueBUuid = (string) ($venueBRes['venue']['uuid'] ?? '');
    $check($venueARes['ok'] && $venueBRes['ok'], 'Venues created in Org A and Org B');

    // Create Tournament in Org A with 5 teams (odd count for BYE test)
    $tournRes = $tournaments->create($orgA, [
        'name'              => "P7 Cup {$suffix}",
        'format'            => 'league',
        'overs_per_innings' => 20,
        'max_teams'         => 16,
    ], $userA);
    $tournUuid = (string) ($tournRes['tournament']['uuid'] ?? '');
    $check($tournRes['ok'], 'Tournament created in Org A');

    $teamUuids = [];
    for ($i = 1; $i <= 5; $i++) {
        $tr = $teams->create($orgA, ['name' => "P7 Team {$i} {$suffix}", 'short_name' => "P7{$i}", 'primary_color' => '#0B1F4D'], $userA);
        $tu = (string) ($tr['team']['uuid'] ?? '');
        $teamUuids[] = $tu;
        $teams->registerInTournament($orgA, $tu, $tournUuid, $userA);
    }

    // Unregistered team in Org A
    $unregRes = $teams->create($orgA, ['name' => "Unregistered XI {$suffix}", 'short_name' => 'UNR', 'primary_color' => '#FF7A00'], $userA);
    $unregUuid = (string) ($unregRes['team']['uuid'] ?? '');

    // 1. Validate Tournament Teams & Venue (reject unregistered team and Org B venue)
    $badTeam = $matches->create($orgA, [
        'tournament_uuid' => $tournUuid,
        'team_a_uuid'     => $teamUuids[0],
        'team_b_uuid'     => $unregUuid,
        'venue_uuid'      => $venueAUuid,
    ], $userA);
    $check(!$badTeam['ok'] && $badTeam['status_code'] === 422, 'Rejects match with team not registered in tournament');

    $badVenue = $matches->create($orgA, [
        'tournament_uuid' => $tournUuid,
        'team_a_uuid'     => $teamUuids[0],
        'team_b_uuid'     => $teamUuids[1],
        'venue_uuid'      => $venueBUuid,
    ], $userA);
    $check(!$badVenue['ok'] && $badVenue['status_code'] === 422, 'Rejects cross-tenant venue assignment');

    // 2. Create Match + Assign Scorer + Toss + Status
    $matchRes = $matches->create($orgA, [
        'tournament_uuid'   => $tournUuid,
        'team_a_uuid'       => $teamUuids[0],
        'team_b_uuid'       => $teamUuids[1],
        'venue_uuid'        => $venueAUuid,
        'scheduled_at'      => '2026-07-01T10:00',
        'overs_per_innings' => 20,
    ], $userA);
    $matchUuid = (string) ($matchRes['match']['uuid'] ?? '');
    $check($matchRes['ok'], 'Valid match created successfully');

    $offRes = $matches->assignOfficial($orgA, $matchUuid, [
        'official_role' => 'primary_scorer',
        'user_uuid'     => $userUuidA,
    ], $userA);
    $check($offRes['ok'], 'Primary Scorer assigned to match');

    $tossRes = $matches->saveTossSetup($orgA, $matchUuid, $teamUuids[0], 'bat', $userA);
    $check($tossRes['ok'], 'Toss setup saved and innings synced');

    $statusRes = $matches->updateStatus($orgA, $matchUuid, 'completed', 'Fixture preservation test', $userA);
    $check($statusRes['ok'], 'Match status updated to completed');

    // 3. Cross-tenant isolation: Org B cannot read Org A match
    $check($matches->repository()->findByUuid($orgB, $matchUuid) === null, 'Org B cannot access Org A match');

    // 4. Generate League Fixtures for 5 teams (10 pairs total; 1 already completed => 9 created, 1 skipped, 5 BYEs)
    $gen1 = $matches->generateFixtures($orgA, [
        'tournament_uuid' => $tournUuid,
        'mode'            => FixtureGenerator::MODE_LEAGUE_SINGLE,
        'start_date'      => '2026-07-02',
    ], $userA);
    $check(
        $gen1['ok']
        && ($gen1['summary']['created_count'] ?? -1) === 9
        && ($gen1['summary']['skipped_duplicates'] ?? -1) === 1
        && count($gen1['summary']['byes'] ?? []) === 5,
        '5-team League generation creates 9 new matches, skips completed match, records 5 BYEs'
    );

    // Completed match must remain untouched
    $afterMatch = $matches->repository()->findByUuid($orgA, $matchUuid);
    $check(($afterMatch['status'] ?? '') === 'completed', 'Completed match is preserved after fixture generation');

    // 5. Regenerating again creates ZERO duplicates
    $gen2 = $matches->generateFixtures($orgA, [
        'tournament_uuid' => $tournUuid,
        'mode'            => FixtureGenerator::MODE_LEAGUE_SINGLE,
    ], $userA);
    $check(($gen2['summary']['created_count'] ?? -1) === 0 && ($gen2['summary']['skipped_duplicates'] ?? -1) === 10, 'Re-running fixture generation creates 0 duplicates');

    $pdo->rollBack();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failed++;
    echo "[ERROR] {$e->getMessage()}\n";
}

echo sprintf("\nPhase 7 Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
