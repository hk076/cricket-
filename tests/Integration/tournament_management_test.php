<?php

declare(strict_types=1);

/**
 * Live MySQL Tournament Management & Tenant Isolation Integration Test
 * Run ONLY on a disposable local test database after Migrations 001-006 and Seed 003:
 *   php tests/Integration/tournament_management_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\AuthService;
use App\Services\OrganizationService;
use App\Services\TournamentService;

$pdo = Database::connection();
$auth = new AuthService();
$orgSvc = new OrganizationService();
$tournSvc = new TournamentService();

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

$uuid = static function (): string {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
};

$pdo->beginTransaction();
try {
    $regA = $auth->register(['full_name' => 'Org A Owner', 'email' => "tm-a-{$suffix}@example.invalid", 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $regB = $auth->register(['full_name' => 'Org B Owner', 'email' => "tm-b-{$suffix}@example.invalid", 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $userAId = (int) ($regA['user']['id'] ?? 0);
    $userBId = (int) ($regB['user']['id'] ?? 0);

    $orgA = $orgSvc->createOrganization($userAId, ['name' => "Runija Org A {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgB = $orgSvc->createOrganization($userBId, ['name' => "Ujjain Org B {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgAId = (int) ($orgA['organization']['id'] ?? 0);
    $orgBId = (int) ($orgB['organization']['id'] ?? 0);

    // 1. Validation rejection
    $bad = $tournSvc->create($orgAId, ['name' => 'X', 'format' => 'bad', 'overs_per_innings' => 0], $userAId);
    $check(!$bad['ok'] && $bad['status_code'] === 422, 'Invalid tournament payload rejected (422)');

    // 2. Create Tournament
    $created = $tournSvc->create($orgAId, [
        'name'                  => "HK Premier Cup {$suffix}",
        'short_name'            => 'HPC',
        'season_label'          => '2026',
        'format'                => 'group_knockout',
        'ball_type'             => 'leather',
        'overs_per_innings'     => 20,
        'balls_per_over'        => 6,
        'max_teams'             => 16,
        'start_date'            => '2026-05-01',
        'end_date'              => '2026-05-20',
        'registration_deadline' => '2026-04-20',
        'entry_fee'             => '3000',
        'entry_fee_currency'    => 'INR',
        'prize_total_pool'      => '75000',
        'prize_winner'          => 'INR 50,000',
        'description'           => 'Annual flagship cricket tournament.',
        'custom_rules'          => 'Max 4 overs per bowler.',
    ], $userAId);
    $check($created['ok'] && ($created['tournament']['status'] ?? '') === 'draft', 'Tournament created as draft');
    $tUuid = (string) ($created['tournament']['uuid'] ?? '');

    // 3. Update Tournament
    $updated = $tournSvc->update($orgAId, $tUuid, [
        'name'                  => "HK Premier Cup Updated {$suffix}",
        'format'                => 'ipl_playoffs',
        'overs_per_innings'     => 16,
        'balls_per_over'        => 6,
        'max_teams'             => 12,
        'entry_fee'             => '3500',
        'prize_total_pool'      => '90000',
        'start_date'            => '2026-05-02',
        'end_date'              => '2026-05-22',
        'registration_deadline' => '2026-04-25',
    ], $userAId);
    $check($updated['ok'] && ($updated['tournament']['format'] ?? '') === 'ipl_playoffs' && (int) ($updated['tournament']['overs_per_innings'] ?? 0) === 16, 'Tournament updated successfully');

    // 4. Add Stages
    $s1 = $tournSvc->addStage($orgAId, $tUuid, ['stage_preset' => 'group_stage', 'stage_order' => 1, 'advancing_teams_count' => 4], $userAId);
    $s2 = $tournSvc->addStage($orgAId, $tUuid, ['stage_preset' => 'semi_final', 'stage_order' => 2, 'advancing_teams_count' => 2], $userAId);
    $s3 = $tournSvc->addStage($orgAId, $tUuid, ['stage_preset' => 'final', 'stage_order' => 3], $userAId);
    $check($s1['ok'] && $s2['ok'] && $s3['ok'], 'Stages created (Group Stage, Semi Final, Final)');

    // 5. Create Multiple Groups & Edit Group
    $gA = $tournSvc->createGroup($orgAId, $tUuid, ['name' => 'Group A', 'stage_uuid' => (string) ($s1['stage']['uuid'] ?? ''), 'sort_order' => 1, 'qualify_count' => 2, 'qualification_rule' => 'Top 2 by points & NRR'], $userAId);
    $gB = $tournSvc->createGroup($orgAId, $tUuid, ['name' => 'Group B', 'stage_uuid' => (string) ($s1['stage']['uuid'] ?? ''), 'sort_order' => 2, 'qualify_count' => 2, 'qualification_rule' => 'Top 2 by points & NRR'], $userAId);
    $check($gA['ok'] && $gB['ok'], 'Multiple groups (Group A & Group B) created');
    $gAUuid = (string) ($gA['group']['uuid'] ?? '');

    $gEdit = $tournSvc->updateGroup($orgAId, $tUuid, $gAUuid, ['name' => 'Pool A', 'stage_uuid' => (string) ($s1['stage']['uuid'] ?? ''), 'sort_order' => 1, 'qualify_count' => 3, 'qualification_rule' => 'Top 3 advance'], $userAId);
    $check($gEdit['ok'], 'Group renamed and qualification rules updated');

    // 6. Assign Org A team succeeds; assigning Org B team is BLOCKED
    $teamStmt = $pdo->prepare('INSERT INTO teams (uuid, organization_id, name, short_name, status) VALUES (?, ?, ?, ?, ?)');
    $teamAUuid = $uuid();
    $teamBUuid = $uuid();
    $teamStmt->execute([$teamAUuid, $orgAId, "Alpha XI {$suffix}", 'AXI', 'active']);
    $teamStmt->execute([$teamBUuid, $orgBId, "Beta XI {$suffix}", 'BXI', 'active']);

    $assignOk = $tournSvc->assignTeamToGroup($orgAId, $tUuid, $gAUuid, $teamAUuid, $userAId);
    $check($assignOk['ok'], 'Org A team assigned to Org A group');
    $assignCross = $tournSvc->assignTeamToGroup($orgAId, $tUuid, $gAUuid, $teamBUuid, $userAId);
    $check(!$assignCross['ok'] && $assignCross['status_code'] === 404, 'Org B team CANNOT be assigned to Org A tournament');

    // 7. Organization Isolation: Org B cannot read/update/publish/archive Org A tournament
    $isoRead = $tournSvc->repository()->findByUuid($orgBId, $tUuid);
    $isoUpdate = $tournSvc->update($orgBId, $tUuid, ['name' => 'Hijack Attempt', 'format' => 'league'], $userBId);
    $isoPub = $tournSvc->publish($orgBId, $tUuid, $userBId);
    $isoArch = $tournSvc->archive($orgBId, $tUuid, $userBId);
    $check($isoRead === null && !$isoUpdate['ok'] && $isoUpdate['status_code'] === 404 && !$isoPub['ok'] && !$isoArch['ok'], 'Organization B blocked from viewing, editing, publishing, or archiving Organization A tournament');

    // 8. Publish Tournament
    $pub = $tournSvc->publish($orgAId, $tUuid, $userAId, 'registration');
    $afterPub = $tournSvc->repository()->findByUuid($orgAId, $tUuid);
    $check($pub['ok'] && ($afterPub['status'] ?? '') === 'registration' && ($afterPub['visibility'] ?? '') === 'public', 'Tournament published to public registration');

    // 9. Archive Tournament & block further edits
    $arch = $tournSvc->archive($orgAId, $tUuid, $userAId);
    $editAfterArch = $tournSvc->update($orgAId, $tUuid, ['name' => 'Should Fail', 'format' => 'league'], $userAId);
    $check($arch['ok'] && !$editAfterArch['ok'] && $editAfterArch['status_code'] === 422, 'Tournament archived and further edits blocked');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo sprintf("\nTournament Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
