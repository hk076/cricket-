<?php

declare(strict_types=1);

/**
 * Live MySQL Organizer Dashboard Tenant Isolation Integration Test
 * Run ONLY on a disposable local test database after Migrations 001-006 and Seed 003:
 *   php tests/Integration/dashboard_isolation_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\OrganizationService;

$pdo = Database::connection();
$auth = new AuthService();
$orgSvc = new OrganizationService();
$dashSvc = new DashboardService();

$suffix = bin2hex(random_bytes(4));
$emailA = "dash-a-{$suffix}@example.invalid";
$emailB = "dash-b-{$suffix}@example.invalid";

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
    $regA = $auth->register(['full_name' => 'Organizer A', 'email' => $emailA, 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $regB = $auth->register(['full_name' => 'Organizer B', 'email' => $emailB, 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $userAId = (int) ($regA['user']['id'] ?? 0);
    $userBId = (int) ($regB['user']['id'] ?? 0);

    $orgA = $orgSvc->createOrganization($userAId, ['name' => "Runija Alpha {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgB = $orgSvc->createOrganization($userBId, ['name' => "Ujjain Beta {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgAId = (int) ($orgA['organization']['id'] ?? 0);
    $orgBId = (int) ($orgB['organization']['id'] ?? 0);

    // Seed Org A: 2 tournaments (1 live, 1 draft), 2 teams, 3 players, 2 matches (1 live, 1 upcoming)
    $tournStmt = $pdo->prepare('INSERT INTO tournaments (uuid, organization_id, name, slug, status, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $tournStmt->execute([$uuid(), $orgAId, "Alpha Premier {$suffix}", "alpha-prem-{$suffix}", 'live', $userAId]);
    $tournA1 = (int) $pdo->lastInsertId();
    $tournStmt->execute([$uuid(), $orgAId, "Alpha Draft {$suffix}", "alpha-draft-{$suffix}", 'draft', $userAId]);

    $teamStmt = $pdo->prepare('INSERT INTO teams (uuid, organization_id, name, short_name, status) VALUES (?, ?, ?, ?, ?)');
    $teamStmt->execute([$uuid(), $orgAId, "Alpha Lions {$suffix}", 'ALI', 'active']);
    $teamA1 = (int) $pdo->lastInsertId();
    $teamStmt->execute([$uuid(), $orgAId, "Alpha Tigers {$suffix}", 'ATI', 'active']);
    $teamA2 = (int) $pdo->lastInsertId();

    $ttStmt = $pdo->prepare('INSERT INTO tournament_teams (uuid, organization_id, tournament_id, team_id, status) VALUES (?, ?, ?, ?, ?)');
    $ttStmt->execute([$uuid(), $orgAId, $tournA1, $teamA1, 'approved']);
    $ttStmt->execute([$uuid(), $orgAId, $tournA1, $teamA2, 'approved']);

    $playerStmt = $pdo->prepare('INSERT INTO players (uuid, organization_id, full_name, status) VALUES (?, ?, ?, ?)');
    $playerStmt->execute([$uuid(), $orgAId, 'Alpha Player 1', 'active']);
    $playerStmt->execute([$uuid(), $orgAId, 'Alpha Player 2', 'active']);
    $playerStmt->execute([$uuid(), $orgAId, 'Alpha Player 3', 'active']);

    $matchStmt = $pdo->prepare('INSERT INTO matches (uuid, organization_id, tournament_id, match_number, title, team_a_id, team_b_id, status, result_summary, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $matchStmt->execute([$uuid(), $orgAId, $tournA1, 1, "Alpha Live Clash {$suffix}", $teamA1, $teamA2, 'live', null, $userAId]);
    $matchStmt->execute([$uuid(), $orgAId, $tournA1, 2, "Alpha Upcoming {$suffix}", $teamA1, $teamA2, 'scheduled', null, $userAId]);

    // Seed Org B: 1 tournament (completed), 2 teams, 1 player, 1 completed match
    $tournStmt->execute([$uuid(), $orgBId, "Beta Cup {$suffix}", "beta-cup-{$suffix}", 'completed', $userBId]);
    $tournB1 = (int) $pdo->lastInsertId();

    $teamStmt->execute([$uuid(), $orgBId, "Beta Royals {$suffix}", 'BRO', 'active']);
    $teamB1 = (int) $pdo->lastInsertId();
    $teamStmt->execute([$uuid(), $orgBId, "Beta Hawks {$suffix}", 'BHA', 'active']);
    $teamB2 = (int) $pdo->lastInsertId();

    $ttStmt->execute([$uuid(), $orgBId, $tournB1, $teamB1, 'approved']);
    $ttStmt->execute([$uuid(), $orgBId, $tournB1, $teamB2, 'approved']);

    $playerStmt->execute([$uuid(), $orgBId, 'Beta Player 1', 'active']);
    $matchStmt->execute([$uuid(), $orgBId, $tournB1, 1, "Beta Final {$suffix}", $teamB1, $teamB2, 'completed', 'Beta Royals won by 5 wickets', $userBId]);

    // Verify Organizer A Dashboard Statistics
    TenantContext::set($userAId, $orgAId, 'org_owner', false, ['org.profile.view', 'audit.view'], (string) $orgA['organization']['uuid'], (string) $orgA['organization']['name']);
    $dashA = $dashSvc->getOverview($orgAId, '', 'all', 1, 10);
    $check($dashA['counts']['total_tournaments'] === 2, 'Org A sees 2 total tournaments');
    $check($dashA['counts']['active_tournaments'] === 1, 'Org A sees 1 active tournament');
    $check($dashA['counts']['live_matches'] === 1, 'Org A sees 1 live match');
    $check($dashA['counts']['upcoming_matches'] === 1, 'Org A sees 1 upcoming match');
    $check($dashA['counts']['total_teams'] === 2, 'Org A sees 2 teams');
    $check($dashA['counts']['total_players'] === 3, 'Org A sees 3 players');
    $check($dashA['match_directory']['total'] === 2, 'Org A match directory contains only Org A matches');

    // Cross-tenant search check: Org A searching Org B match title must return 0 results
    $crossSearchA = $dashSvc->getOverview($orgAId, "Beta Final {$suffix}", 'all', 1, 10);
    $check($crossSearchA['match_directory']['total'] === 0, 'Org A search NEVER returns Org B matches');

    // Verify Organizer B Dashboard Statistics
    TenantContext::set($userBId, $orgBId, 'org_owner', false, ['org.profile.view', 'audit.view'], (string) $orgB['organization']['uuid'], (string) $orgB['organization']['name']);
    $dashB = $dashSvc->getOverview($orgBId, '', 'all', 1, 10);
    $check($dashB['counts']['total_tournaments'] === 1, 'Org B sees 1 total tournament');
    $check($dashB['counts']['active_tournaments'] === 0, 'Org B sees 0 active tournaments');
    $check($dashB['counts']['live_matches'] === 0, 'Org B sees 0 live matches');
    $check($dashB['counts']['upcoming_matches'] === 0, 'Org B sees 0 upcoming matches');
    $check($dashB['counts']['total_players'] === 1, 'Org B sees 1 player');
    $check(count($dashB['recent_results']) === 1, 'Org B sees 1 completed recent result');

    // Search + status filter check on Org A using unique :q1..:q4 placeholders
    $filteredA = $dashSvc->getOverview($orgAId, "Alpha Live", 'live', 1, 1);
    $check($filteredA['match_directory']['total'] === 1 && $filteredA['match_directory']['total_pages'] === 1, 'Org A search + live filter works without HY093 placeholder errors');

    $pageA = $dashSvc->getOverview($orgAId, '', 'all', 2, 1);
    $check(count($pageA['match_directory']['items']) === 1 && $pageA['match_directory']['total_pages'] === 2, 'Org A pagination page 2 of 2 returns 1 match');

    TenantContext::clear();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo sprintf("\nDashboard Integration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
