<?php

declare(strict_types=1);

/**
 * Phase 10 Live MySQL Integration Test — Public Cricket Website Isolation & Live Match Center
 * Usage: php tests/Integration/public_website_isolation_test.php
 *
 * Uses an auto-rollback PDO transaction so zero test artifacts persist.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\PublicCache;
use App\Services\PublicCricketService;

$pdo = Database::connection();
$tmpCache = new PublicCache(sys_get_temp_dir() . '/hk_pub_int_' . bin2hex(random_bytes(4)));
$service = new PublicCricketService(cache: $tmpCache);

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

$hasForbiddenKey = static function (mixed $node) use (&$hasForbiddenKey): bool {
    $forbidden = ['email', 'phone', 'manager_phone', 'password_hash', 'settings_json', 'organization_id'];
    if (!is_array($node)) {
        return false;
    }
    foreach ($node as $k => $v) {
        if (is_string($k) && in_array($k, $forbidden, true)) {
            return true;
        }
        if ($hasForbiddenKey($v)) {
            return true;
        }
    }
    return false;
};

$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(4));

    // 1. Seed dummy user (recorder FK)
    $userUuid = $makeUuid();
    $uStmt = $pdo->prepare(
        'INSERT INTO users (uuid, full_name, email, password_hash, status) VALUES (:uuid, :name, :email, :pw, \'active\')'
    );
    $uStmt->execute([
        ':uuid'  => $userUuid,
        ':name'  => 'Scorer ' . $suffix,
        ':email' => 'scorer_' . $suffix . '@example.test',
        ':pw'    => password_hash('Secret#1234', PASSWORD_DEFAULT),
    ]);
    $userId = (int) $pdo->lastInsertId();

    // 2. Active Org A + Suspended Org B
    $orgAUuid = $makeUuid();
    $orgBUuid = $makeUuid();
    $orgStmt = $pdo->prepare(
        'INSERT INTO organizations (uuid, name, slug, status) VALUES (:uuid, :name, :slug, :status)'
    );
    $orgStmt->execute([':uuid' => $orgAUuid, ':name' => 'Org A ' . $suffix, ':slug' => 'org-a-' . $suffix, ':status' => 'active']);
    $orgAId = (int) $pdo->lastInsertId();

    $orgStmt->execute([':uuid' => $orgBUuid, ':name' => 'Org B Suspended ' . $suffix, ':slug' => 'org-b-' . $suffix, ':status' => 'suspended']);
    $orgBId = (int) $pdo->lastInsertId();

    // 3. Tournaments: A-Public (live), A-Private (live), A-Draft (public visibility but draft status), B-Public (suspended org)
    $tStmt = $pdo->prepare(
        'INSERT INTO tournaments (uuid, organization_id, name, slug, format, overs_per_innings, balls_per_over, visibility, status)
         VALUES (:uuid, :org_id, :name, :slug, \'league\', 5, 6, :vis, :status)'
    );
    $tPubUuid = $makeUuid();
    $tStmt->execute([':uuid' => $tPubUuid, ':org_id' => $orgAId, ':name' => 'Public Cup ' . $suffix, ':slug' => 'pub-' . $suffix, ':vis' => 'public', ':status' => 'live']);
    $tPubId = (int) $pdo->lastInsertId();

    $tPrivUuid = $makeUuid();
    $tStmt->execute([':uuid' => $tPrivUuid, ':org_id' => $orgAId, ':name' => 'Private Cup ' . $suffix, ':slug' => 'priv-' . $suffix, ':vis' => 'private', ':status' => 'live']);
    $tPrivId = (int) $pdo->lastInsertId();

    $tDraftUuid = $makeUuid();
    $tStmt->execute([':uuid' => $tDraftUuid, ':org_id' => $orgAId, ':name' => 'Draft Cup ' . $suffix, ':slug' => 'draft-' . $suffix, ':vis' => 'public', ':status' => 'draft']);

    $tSuspUuid = $makeUuid();
    $tStmt->execute([':uuid' => $tSuspUuid, ':org_id' => $orgBId, ':name' => 'Suspended Cup ' . $suffix, ':slug' => 'susp-' . $suffix, ':vis' => 'public', ':status' => 'live']);

    // 4. Teams & Players with private phone/email
    $tmStmt = $pdo->prepare(
        'INSERT INTO teams (uuid, organization_id, name, short_name, manager_name, manager_phone, status)
         VALUES (:uuid, :org_id, :name, :short_name, :mgr, :phone, \'active\')'
    );
    $teamAUuid = $makeUuid();
    $tmStmt->execute([':uuid' => $teamAUuid, ':org_id' => $orgAId, ':name' => 'Lions ' . $suffix, ':short_name' => 'LIO', ':mgr' => 'Mgr A', ':phone' => '9876543210']);
    $teamAId = (int) $pdo->lastInsertId();

    $teamBUuid = $makeUuid();
    $tmStmt->execute([':uuid' => $teamBUuid, ':org_id' => $orgAId, ':name' => 'Tigers ' . $suffix, ':short_name' => 'TIG', ':mgr' => 'Mgr B', ':phone' => '9876543211']);
    $teamBId = (int) $pdo->lastInsertId();

    $ttStmt = $pdo->prepare(
        'INSERT INTO tournament_teams (uuid, organization_id, tournament_id, team_id, status) VALUES (:uuid, :org_id, :tourn_id, :team_id, \'approved\')'
    );
    $ttStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':team_id' => $teamAId]);
    $ttStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':team_id' => $teamBId]);
    $ttStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPrivId, ':team_id' => $teamAId]);
    $ttStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPrivId, ':team_id' => $teamBId]);

    $pStmt = $pdo->prepare(
        'INSERT INTO players (uuid, organization_id, full_name, batting_style, player_role, phone, email, status)
         VALUES (:uuid, :org_id, :name, \'right_hand\', \'all_rounder\', :phone, :email, \'active\')'
    );
    $p1Uuid = $makeUuid();
    $pStmt->execute([':uuid' => $p1Uuid, ':org_id' => $orgAId, ':name' => 'Alpha Batter', ':phone' => '9000000001', ':email' => 'alpha@example.test']);
    $p1Id = (int) $pdo->lastInsertId();

    $p2Uuid = $makeUuid();
    $pStmt->execute([':uuid' => $p2Uuid, ':org_id' => $orgAId, ':name' => 'Beta Batter', ':phone' => '9000000002', ':email' => 'beta@example.test']);
    $p2Id = (int) $pdo->lastInsertId();

    $p3Uuid = $makeUuid();
    $pStmt->execute([':uuid' => $p3Uuid, ':org_id' => $orgAId, ':name' => 'Gamma Bowler', ':phone' => '9000000003', ':email' => 'gamma@example.test']);
    $p3Id = (int) $pdo->lastInsertId();

    $tpStmt = $pdo->prepare(
        'INSERT INTO team_players (uuid, organization_id, tournament_id, team_id, player_id, is_captain, status)
         VALUES (:uuid, :org_id, :tourn_id, :team_id, :player_id, :cap, \'active\')'
    );
    $tpStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':team_id' => $teamAId, ':player_id' => $p1Id, ':cap' => 1]);
    $tpStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':team_id' => $teamAId, ':player_id' => $p2Id, ':cap' => 0]);
    $tpStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':team_id' => $teamBId, ':player_id' => $p3Id, ':cap' => 1]);

    // 5. Public LIVE match + Private/Unlisted match
    $mStmt = $pdo->prepare(
        'INSERT INTO matches (uuid, organization_id, tournament_id, match_number, title, team_a_id, team_b_id, overs_per_innings, balls_per_over, max_legal_balls_per_innings, status, visibility)
         VALUES (:uuid, :org_id, :tourn_id, :mno, :title, :ta, :tb, 5, 6, 30, \'live\', :vis)'
    );
    $pubMatchUuid = $makeUuid();
    $mStmt->execute([':uuid' => $pubMatchUuid, ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':mno' => 1, ':title' => 'Public Live Match', ':ta' => $teamAId, ':tb' => $teamBId, ':vis' => 'public']);
    $pubMatchId = (int) $pdo->lastInsertId();

    $unlistedMatchUuid = $makeUuid();
    $mStmt->execute([':uuid' => $unlistedMatchUuid, ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':mno' => 2, ':title' => 'Unlisted Match', ':ta' => $teamAId, ':tb' => $teamBId, ':vis' => 'unlisted']);

    $privMatchUuid = $makeUuid();
    $mStmt->execute([':uuid' => $privMatchUuid, ':org_id' => $orgAId, ':tourn_id' => $tPrivId, ':mno' => 1, ':title' => 'Private Match', ':ta' => $teamAId, ':tb' => $teamBId, ':vis' => 'public']);
    $privMatchId = (int) $pdo->lastInsertId();

    // 6. Chasing innings (target 41, 10 runs scored in 1.0 over => RRR = (41-10)/(24/6) = 7.75)
    $innStmt = $pdo->prepare(
        'INSERT INTO match_innings (uuid, organization_id, tournament_id, match_id, innings_number, batting_team_id, bowling_team_id, max_legal_balls, target_runs, status)
         VALUES (:uuid, :org_id, :tourn_id, :match_id, 2, :bat, :bowl, 30, 41, \'in_progress\')'
    );
    $innStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':match_id' => $pubMatchId, ':bat' => $teamAId, ':bowl' => $teamBId]);
    $innId = (int) $pdo->lastInsertId();

    $evStmt = $pdo->prepare(
        'INSERT INTO ball_events (uuid, organization_id, match_id, innings_id, event_seq, idempotency_key, legal_ball_number, over_number, ball_in_over, striker_player_id, non_striker_player_id, bowler_player_id, is_legal_delivery, runs_batter, runs_extra, runs_penalty, total_runs, extra_type, is_boundary_four, is_boundary_six, recorded_by_user_id)
         VALUES (:uuid, :org_id, :match_id, :inn_id, :seq, :idem, :lbn, 0, :bio, :str, :nstr, :bwl, 1, :rb, 0, 0, :tot, \'none\', :f4, :f6, :uid)'
    );
    $balls = [
        [1, 4, 1, 0],
        [2, 6, 0, 1],
        [3, 0, 0, 0],
        [4, 0, 0, 0],
        [5, 0, 0, 0],
        [6, 0, 0, 0],
    ];
    foreach ($balls as [$seq, $rb, $f4, $f6]) {
        $evStmt->execute([
            ':uuid'     => $makeUuid(),
            ':org_id'   => $orgAId,
            ':match_id' => $pubMatchId,
            ':inn_id'   => $innId,
            ':seq'      => $seq,
            ':idem'     => 'pub_int_' . $suffix . '_' . $seq,
            ':lbn'      => $seq,
            ':bio'      => $seq,
            ':str'      => $p1Id,
            ':nstr'     => $p2Id,
            ':bwl'      => $p3Id,
            ':rb'       => $rb,
            ':tot'      => $rb,
            ':f4'       => $f4,
            ':f6'       => $f6,
            ':uid'      => $userId,
        ]);
    }

    // Also add private tournament player_match_statistics row that MUST NOT leak into public player profile
    $pmsStmt = $pdo->prepare(
        'INSERT INTO player_match_statistics (uuid, organization_id, tournament_id, match_id, innings_id, team_id, player_id, batting_position, runs_scored, balls_faced, is_out)
         VALUES (:uuid, :org_id, :tourn_id, :match_id, :inn_id, :team_id, :player_id, 1, :runs, :balls, 0)'
    );
    $pmsStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPubId, ':match_id' => $pubMatchId, ':inn_id' => $innId, ':team_id' => $teamAId, ':player_id' => $p1Id, ':runs' => 10, ':balls' => 6]);

    // Private match innings for private stat leakage test
    $innStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPrivId, ':match_id' => $privMatchId, ':bat' => $teamAId, ':bowl' => $teamBId]);
    $privInnId = (int) $pdo->lastInsertId();
    $pmsStmt->execute([':uuid' => $makeUuid(), ':org_id' => $orgAId, ':tourn_id' => $tPrivId, ':match_id' => $privMatchId, ':inn_id' => $privInnId, ':team_id' => $teamAId, ':player_id' => $p1Id, ':runs' => 99, ':balls' => 20]);

    // 7. Execute Public Service Assertions
    $tournaments = $service->getTournamentListing($suffix);
    $tUuids = array_column($tournaments, 'uuid');
    $check(in_array($tPubUuid, $tUuids, true), 'Public listing includes active public tournament');
    $check(!in_array($tPrivUuid, $tUuids, true), 'Public listing hides private tournament');
    $check(!in_array($tDraftUuid, $tUuids, true), 'Public listing hides draft tournament');
    $check(!in_array($tSuspUuid, $tUuids, true), 'Public listing hides suspended org tournament');

    $check($service->getTournamentDetail($tPrivUuid) === null, 'Private tournament detail returns null');
    $check($service->getTournamentDetail($tSuspUuid) === null, 'Suspended org tournament detail returns null');
    $check($service->getLiveMatchCenter($unlistedMatchUuid) === null, 'Unlisted match center returns null');
    $check($service->getLiveMatchCenter($privMatchUuid) === null, 'Private tournament match center returns null');

    $mc = $service->getLiveMatchCenter($pubMatchUuid);
    $check($mc !== null, 'Public live match center resolves cleanly');
    $check(($mc['live']['score_text'] ?? '') === '10/0', 'Live match center computes exact score 10/0');
    $check(($mc['live']['overs_text'] ?? '') === '1.0', 'Live match center computes exact overs 1.0');
    $check((float) ($mc['live']['run_rate'] ?? 0) === 10.0, 'Live match center computes exact CRR 10.00');
    $check((float) ($mc['live']['required_rr'] ?? 0) === 7.75, 'Live match center computes exact RRR 7.75');
    $check(count($mc['live']['last_six'] ?? []) === 6, 'Live match center returns last six deliveries');
    $check(count($mc['live']['commentary'] ?? []) === 6, 'Live match center returns ball-by-ball commentary');
    $check(!$hasForbiddenKey($mc), 'Public match center payload contains zero forbidden PII/tenant keys');

    $teamProf = $service->getTeamProfile($teamAUuid);
    $check($teamProf !== null && !$hasForbiddenKey($teamProf), 'Public team profile strips manager_phone and internal IDs');

    $playerProf = $service->getPlayerProfile($p1Uuid);
    $check($playerProf !== null && !$hasForbiddenKey($playerProf), 'Public player profile strips email/phone and internal IDs');
    $check((int) ($playerProf['career']['runs_scored'] ?? -1) === 10, 'Public player stats exclude private tournament 99 runs (shows only public 10)');
} finally {
    $pdo->rollBack();
}

echo "\nPhase 10 Integration Results: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
