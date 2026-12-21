<?php

declare(strict_types=1);

/**
 * Live MySQL Cross-Tenant Isolation Integration Test
 * Run ONLY on a disposable local test database after Migrations 001-006 and Seed 003:
 *   php tests/Integration/tenant_isolation_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\AuthService;
use App\Services\OrganizationService;

$pdo = Database::connection();
$orgSvc = new OrganizationService();
$auth = new AuthService();

$suffix = bin2hex(random_bytes(4));
$emailA = "org-a-{$suffix}@example.invalid";
$emailB = "org-b-{$suffix}@example.invalid";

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
    $regA = $auth->register(['full_name' => 'Org A Owner', 'email' => $emailA, 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $regB = $auth->register(['full_name' => 'Org B Owner', 'email' => $emailB, 'password' => 'StrongPass@123', 'password_confirmation' => 'StrongPass@123'], '127.0.0.1');
    $userAId = (int) ($regA['user']['id'] ?? 0);
    $userBId = (int) ($regB['user']['id'] ?? 0);

    $orgA = $orgSvc->createOrganization($userAId, ['name' => "Tenant Alpha {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgB = $orgSvc->createOrganization($userBId, ['name' => "Tenant Beta {$suffix}", 'timezone' => 'Asia/Kolkata']);
    $orgAId = (int) ($orgA['organization']['id'] ?? 0);
    $orgBId = (int) ($orgB['organization']['id'] ?? 0);
    $orgBUuid = (string) ($orgB['organization']['uuid'] ?? '');

    $membersB = $orgSvc->repository()->listMembers($orgBId);
    $memberBUuid = (string) ($membersB[0]['member_uuid'] ?? '');

    // 1. User A tries to switch into Org B -> MUST BE DENIED (403)
    $switchRes = $orgSvc->switchOrganization($userAId, $orgBUuid);
    $check(!$switchRes['ok'] && $switchRes['status_code'] === 403, 'User A cannot switch into Organization B');

    // 2. Org A tries to change role of Org B member (IDOR) -> MUST BE DENIED (404 scoped)
    $roleRes = $orgSvc->assignMemberRole($orgAId, $memberBUuid, 'scorer', $userAId);
    $check(!$roleRes['ok'] && $roleRes['status_code'] === 404, 'Org A cannot modify Org B member role (IDOR blocked)');

    // 3. Org A tries to remove Org B member (IDOR) -> MUST BE DENIED (404 scoped)
    $remRes = $orgSvc->removeMember($orgAId, $memberBUuid, $userAId);
    $check(!$remRes['ok'] && $remRes['status_code'] === 404, 'Org A cannot remove Org B member (IDOR blocked)');

    // 4. Org A tries to invite user with platform super_admin role -> MUST BE DENIED
    $invRes = $orgSvc->inviteUser($orgAId, "evil-{$suffix}@example.invalid", 'super_admin', $userAId);
    $check(!$invRes['ok'], 'Org A cannot assign platform super_admin role via invitation');

    // 5. Org A member list does NOT contain Org B user
    $membersA = $orgSvc->repository()->listMembers($orgAId);
    $emailsInA = array_column($membersA, 'email');
    $check(!in_array($emailB, $emailsInA, true), 'Org A member list never exposes Org B users');
} finally {
    // Always rollback disposable test records
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo sprintf("\nIntegration Summary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
