<?php

declare(strict_types=1);

/**
 * Live MySQL Team & Player Management + Tenant Isolation Integration Test
 * Run ONLY on a disposable local test database after Migrations 001-007 and Seed 003:
 *   php tests/Integration/team_player_management_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\AuthService;
use App\Services\OrganizationService;
use App\Services\PlayerService;
use App\Services\TeamService;
use App\Services\TournamentService;

$pdo = Database::connection();
$auth = new AuthService();
$orgSvc = new OrganizationService();
$tournSvc = new TournamentService();
$teamSvc = new TeamService();
$playerSvc = new PlayerService();

$suffix = bin2hex(random_bytes(4));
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
    $regA = $auth->register(['full_name' => 'Org A Owner', 'email' => "tp-a-{$suffix}@example.invalid", 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $regB = $auth->register(['full_name' => 'Org B Owner', 'email' => "tp-b-{$suffix}@example.invalid", 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $userAId = (int) ($regA['user']['id'] ?? 0);
    $userBId = (int) ($regB['user']['id'] ?? 0);

    $orgA = $orgSvc->createOrganization($userAId, ['name' => "Runija Clubs {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgB = $orgSvc->createOrganization($userBId, ['name' => "Ujjain Clubs {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgAId = (int) ($orgA['organization']['id'] ?? 0);
    $orgBId = (int) ($orgB['organization']['id'] ?? 0);

    // 1. Team CRUD + duplicate team name blocking
    $teamA = $teamSvc->create($orgAId, ['name' => "Runija Lions {$suffix}", 'short_name' => 'RLI', 'city' => 'Runija', 'manager_name' => 'Vikram'], $userAId);
    $check($teamA['ok'], 'Team created in Org A');
    $teamAUuid = (string) ($teamA['team']['uuid'] ?? '');

    $dupTeam = $teamSvc->create($orgAId, ['name' => "Runija Lions {$suffix}", 'short_name' => 'RL2'], $userAId);
    $check(!$dupTeam['ok'] && $dupTeam['status_code'] === 422, 'Duplicate team name rejected inside Org A');

    $updTeam = $teamSvc->update($orgAId, $teamAUuid, ['name' => "Runija Lions XI {$suffix}", 'short_name' => 'RLX', 'city' => 'Runija'], $userAId);
    $check($updTeam['ok'] && ($updTeam['team']['short_name'] ?? '') === 'RLX', 'Team updated successfully');

    // 2. Player CRUD + duplicate identity protection
    $phoneNum = '99000' . str_pad((string) random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
    $p1 = $playerSvc->create($orgAId, ['full_name' => 'Arjun Sharma', 'batting_style' => 'right_hand', 'player_role' => 'batter', 'phone' => $phoneNum, 'city' => 'Runija'], $userAId);
    $check($p1['ok'], 'Player 1 created');
    $p1Uuid = (string) ($p1['player']['uuid'] ?? '');

    $dupPhone = $playerSvc->create($orgAId, ['full_name' => 'Arjun Duplicate', 'phone' => $phoneNum, 'city' => 'Indore'], $userAId);
    $check(!$dupPhone['ok'] && !empty($dupPhone['duplicate']), 'Duplicate player by phone blocked');

    $p2 = $playerSvc->create($orgAId, ['full_name' => 'Karan Patel', 'batting_style' => 'left_hand', 'player_role' => 'all_rounder', 'city' => 'Runija'], $userAId);
    $check($p2['ok'], 'Player 2 created');
    $p2Uuid = (string) ($p2['player']['uuid'] ?? '');

    // 3. Squad membership, Captain & Vice Captain
    $add1 = $teamSvc->addPlayerToSquad($orgAId, $teamAUuid, $p1Uuid, $userAId, null, 7, false);
    $add2 = $teamSvc->addPlayerToSquad($orgAId, $teamAUuid, $p2Uuid, $userAId, null, 12, true);
    $check($add1['ok'] && $add2['ok'], 'Players added to club squad');

    $dupAdd = $teamSvc->addPlayerToSquad($orgAId, $teamAUuid, $p1Uuid, $userAId);
    $check(!$dupAdd['ok'], 'Duplicate active squad membership blocked');

    $setC = $teamSvc->setSquadLeadership($orgAId, $teamAUuid, $p1Uuid, 'captain', $userAId);
    $setVC = $teamSvc->setSquadLeadership($orgAId, $teamAUuid, $p2Uuid, 'vice_captain', $userAId);
    $check($setC['ok'] && $setVC['ok'], 'Captain and Vice Captain assigned');

    // 4. Historical preservation: removing player sets status = 'released', never deletes row
    $rem = $teamSvc->removePlayerFromSquad($orgAId, $teamAUuid, $p1Uuid, $userAId);
    $history = $playerSvc->repository()->getMembershipHistory($orgAId, (int) ($p1['player']['id'] ?? 0));
    $check($rem['ok'] && count($history) === 1 && ($history[0]['status'] ?? '') === 'released', 'Released player membership preserved historically');

    // 5. Tournament registration
    $tourn = $tournSvc->create($orgAId, ['name' => "Runija Cup {$suffix}", 'format' => 'league', 'overs_per_innings' => 20], $userAId);
    $tournUuid = (string) ($tourn['tournament']['uuid'] ?? '');
    $regTeam = $teamSvc->registerInTournament($orgAId, $teamAUuid, $tournUuid, $userAId);
    $regDup = $teamSvc->registerInTournament($orgAId, $teamAUuid, $tournUuid, $userAId);
    $check($regTeam['ok'] && !$regDup['ok'], 'Team registered in tournament and duplicate registration blocked');

    // 6. Archive instead of deleting team that has dependencies
    $delOrArch = $teamSvc->deleteOrArchive($orgAId, $teamAUuid, $userAId);
    $check($delOrArch['ok'] && ($delOrArch['action'] ?? '') === 'archived', 'Team with history archived instead of hard-deleted');

    // 7. CSV import deduplicates existing Arjun & creates new player
    $csv = "full_name,batting_style,player_role,phone,city,jersey_number\n" .
           "Arjun Sharma,right_hand,batter,{$phoneNum},Runija,7\n" .
           "Deepak Verma,left_hand,bowler,9988776655,Runija,99\n";
    $csvRes = $playerSvc->importFromCsvString($orgAId, $csv, $userAId);
    $check($csvRes['ok'] && ($csvRes['summary']['created'] ?? 0) === 1 && ($csvRes['summary']['reused'] ?? 0) === 1, 'CSV import creates new player and reuses duplicate without duplication');

    // 8. Tenant isolation: Org B cannot access or mutate Org A team/player/squad
    $isoTeam = $teamSvc->update($orgBId, $teamAUuid, ['name' => 'Hijack', 'short_name' => 'HJK'], $userBId);
    $isoPlayer = $playerSvc->update($orgBId, $p1Uuid, ['full_name' => 'Hijack Player'], $userBId);
    $teamB = $teamSvc->create($orgBId, ['name' => "Ujjain Team {$suffix}", 'short_name' => 'UJT'], $userBId);
    $crossSquad = $teamSvc->addPlayerToSquad($orgBId, (string) ($teamB['team']['uuid'] ?? ''), $p1Uuid, $userBId);
    $check(!$isoTeam['ok'] && $isoTeam['status_code'] === 404 && !$isoPlayer['ok'] && $isoPlayer['status_code'] === 404 && !$crossSquad['ok'] && $crossSquad['status_code'] === 404, 'Cross-tenant team, player, and squad mutations blocked (404)');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo sprintf("\nTeam & Player Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
