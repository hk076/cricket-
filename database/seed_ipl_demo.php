<?php

declare(strict_types=1);

/**
 * Idempotent Realistic IPL Demo Season Seeder (Phase 16)
 * Usage: php database/seed_ipl_demo.php
 *
 * Enriches the active dev tournament & match with REAL ball_events (Wagon Wheel,
 * Pitch Map, shot types, speeds, rich commentary), player_match_statistics (MVP),
 * DRS reviews, Impact Player substitution, Sponsors, Live Auction Room, and Officials.
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\IplProHelper;
use App\Services\Phase15Helper;

$pdo = Database::connection();

$match = $pdo->query('SELECT * FROM matches ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
if (!is_array($match)) {
    exit("No match found in DB. Create a tournament & match first.\n");
}

$orgId = (int) $match['organization_id'];
$tournId = (int) $match['tournament_id'];
$matchId = (int) $match['id'];
$teamAId = (int) $match['team_a_id'];
$teamBId = (int) $match['team_b_id'];
$userId = (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1);

$players = $pdo->prepare('SELECT id, full_name FROM players WHERE organization_id = :org_id ORDER BY id ASC LIMIT 10');
$players->execute([':org_id' => $orgId]);
$pRows = $players->fetchAll(PDO::FETCH_ASSOC) ?: [];
if (count($pRows) < 2) {
    exit("Need at least 2 players in organization {$orgId}.\n");
}
$p1 = (int) $pRows[0]['id'];
$p1Name = (string) $pRows[0]['full_name'];
$p2 = (int) $pRows[1]['id'];
$p2Name = (string) $pRows[1]['full_name'];

// 1. Seed Tournament Sponsors if empty
$spCount = (int) $pdo->query("SELECT COUNT(*) FROM tournament_sponsors WHERE organization_id = {$orgId}")->fetchColumn();
if ($spCount === 0) {
    $spIns = $pdo->prepare(
        'INSERT INTO tournament_sponsors (uuid, organization_id, tournament_id, name, tagline, website_url, logo_color, tier, sort_order, is_active, impressions_count, clicks_count)
         VALUES (:uuid, :org_id, :tid, :name, :tag, :url, :col, :tier, :ord, 1, :imp, :clk)'
    );
    $spIns->execute([
        ':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':tid' => $tournId,
        ':name' => 'HK Computers Runija', ':tag' => 'Digital & Broadcast Partner',
        ':url' => 'https://github.com/hk076/cricket-', ':col' => '#0b1f4d', ':tier' => 'title',
        ':ord' => 1, ':imp' => 1420, ':clk' => 118,
    ]);
    $spIns->execute([
        ':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':tid' => $tournId,
        ':name' => 'Malwa Royal Motors', ':tag' => 'Official Powerplay Partner',
        ':url' => 'https://github.com/hk076/cricket-', ':col' => '#ea580c', ':tier' => 'gold',
        ':ord' => 2, ':imp' => 980, ':clk' => 64,
    ]);
    echo "Seeded 2 sponsors.\n";
}

// 2. Seed Live Match Innings + Real ball_events (Wagon Wheel & Pitch Map) if empty
$beCount = (int) $pdo->query("SELECT COUNT(*) FROM ball_events WHERE match_id = {$matchId}")->fetchColumn();
if ($beCount === 0) {
    $pdo->prepare('DELETE FROM innings_state WHERE match_id = :mid')->execute([':mid' => $matchId]);
    $pdo->prepare('DELETE FROM match_innings WHERE match_id = :mid')->execute([':mid' => $matchId]);
    $pdo->prepare('DELETE FROM player_match_statistics WHERE match_id = :mid')->execute([':mid' => $matchId]);

    $innIns = $pdo->prepare(
        "INSERT INTO match_innings (uuid, organization_id, tournament_id, match_id, innings_number, is_super_over, batting_team_id, bowling_team_id, max_legal_balls, target_runs, status, started_at_utc)
         VALUES (:uuid, :org_id, :tid, :mid, :num, 0, :bat, :bowl, 120, :tgt, :st, UTC_TIMESTAMP())"
    );

    // Innings 1 (Team A: 42/1 in 4.0 ov)
    $inn1Uuid = Phase15Helper::buildUuidV4();
    $innIns->execute([':uuid' => $inn1Uuid, ':org_id' => $orgId, ':tid' => $tournId, ':mid' => $matchId, ':num' => 1, ':bat' => $teamAId, ':bowl' => $teamBId, ':tgt' => null, ':st' => 'completed']);
    $inn1Id = (int) $pdo->lastInsertId();

    // Innings 2 (Team B chase: 35/1 in 3.0 ov chasing 43!)
    $inn2Uuid = Phase15Helper::buildUuidV4();
    $innIns->execute([':uuid' => $inn2Uuid, ':org_id' => $orgId, ':tid' => $tournId, ':mid' => $matchId, ':num' => 2, ':bat' => $teamBId, ':bowl' => $teamAId, ':tgt' => 43, ':st' => 'in_progress']);
    $inn2Id = (int) $pdo->lastInsertId();

    $ballIns = $pdo->prepare(
        'INSERT INTO ball_events (uuid, organization_id, match_id, innings_id, event_seq, idempotency_key, legal_ball_number, over_number, ball_in_over, striker_player_id, non_striker_player_id, bowler_player_id, is_legal_delivery, is_free_hit, runs_batter, runs_extra, runs_penalty, total_runs, extra_type, is_boundary_four, is_boundary_six, wagon_x, wagon_y, pitch_x, pitch_y, shot_type, ball_speed_kmph, is_powerplay, commentary_text, is_reversed, recorded_by_user_id, recorded_at_utc)
         VALUES (:uuid, :org_id, :mid, :iid, :seq, :ikey, :lbn, :ov, :bio, :str, :nstr, :bwl, 1, 0, :rb, 0, 0, :tot, "none", :i4, :i6, :wx, :wy, :px, :py, :shot, :spd, 1, :cmt, 0, :uid, UTC_TIMESTAMP())'
    );
    $wktIns = $pdo->prepare(
        'INSERT INTO ball_dismissals (uuid, organization_id, match_id, innings_id, ball_event_id, dismissed_player_id, dismissal_type, bowler_credited, bowler_player_id, notes)
         VALUES (:uuid, :org_id, :mid, :iid, :beid, :dp, "caught", 1, :bp, :sum)'
    );

    $seedInnings = static function (int $iid, int $striker, int $nonStriker, int $bowler, string $sName, string $bName, array $overs) use ($pdo, $ballIns, $wktIns, $orgId, $matchId, $userId): array {
        $seq = 0; $lbn = 0; $runs = 0; $wkts = 0; $fours = 0; $sixes = 0;
        foreach ($overs as $ovIdx => $balls) {
            foreach ($balls as $bIdx => $spec) {
                $seq++; $lbn++;
                [$rb, $wx, $wy, $px, $py, $shot, $spd, $isW] = $spec;
                $i4 = $rb === 4 ? 1 : 0;
                $i6 = $rb === 6 ? 1 : 0;
                $runs += $rb; $fours += $i4; $sixes += $i6;
                $cmt = IplProHelper::generateRichCommentary([
                    'runs_batter' => $rb, 'extra_type' => 'none', 'is_wicket' => $isW,
                    'is_boundary_four' => $i4, 'is_boundary_six' => $i6,
                    'shot_type' => $shot, 'ball_speed_kmph' => $spd,
                ], $sName, $bName);
                $ballIns->execute([
                    ':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':mid' => $matchId, ':iid' => $iid,
                    ':seq' => $seq, ':ikey' => "seed-{$iid}-{$seq}", ':lbn' => $lbn, ':ov' => $ovIdx, ':bio' => $bIdx + 1,
                    ':str' => $striker, ':nstr' => $nonStriker, ':bwl' => $bowler,
                    ':rb' => $rb, ':tot' => $rb, ':i4' => $i4, ':i6' => $i6,
                    ':wx' => $wx, ':wy' => $wy, ':px' => $px, ':py' => $py,
                    ':shot' => $shot, ':spd' => $spd, ':cmt' => $cmt, ':uid' => $userId,
                ]);
                if ($isW) {
                    $wkts++;
                    $beId = (int) $pdo->lastInsertId();
                    $wktIns->execute([
                        ':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':mid' => $matchId, ':iid' => $iid, ':beid' => $beId,
                        ':dp' => $striker, ':bp' => $bowler, ':sum' => "c Fielder b {$bName}",
                    ]);
                }
            }
        }
        return ['runs' => $runs, 'wkts' => $wkts, 'legal' => $lbn, 'fours' => $fours, 'sixes' => $sixes];
    };

    $s1 = $seedInnings($inn1Id, $p1, $p2, $p2, $p1Name, $p2Name, [
        [[1, 32, -28, 12, 42, 'flick', 132.4, 0], [4, 78, -56, 8, 28, 'cover_drive', 135.1, 0], [0, 8, -15, 2, 48, 'defensive', 134.0, 0], [6, -72, -74, -18, 72, 'pull_shot', 139.2, 0], [2, -45, 32, 6, 36, 'straight_drive', 133.0, 0], [1, 40, 22, -6, 52, 'cut_shot', 136.5, 0]],
        [[4, 82, 34, 15, 22, 'straight_drive', 137.0, 0], [0, -10, -12, 0, 50, 'defensive', 135.5, 0], [2, -38, -28, -8, 44, 'sweep', 96.4, 0], [0, 24, -40, 4, 14, 'edge', 138.2, 1], [1, 22, 48, 10, 38, 'flick', 134.8, 0], [4, -84, 18, -12, 62, 'cut_shot', 131.9, 0]],
        [[6, 12, -96, 6, 18, 'lofted_six', 129.0, 0], [1, 38, -16, -4, 46, 'cover_drive', 134.0, 0], [2, 54, 44, 14, 34, 'flick', 133.3, 0], [4, -68, -62, -16, 68, 'hook_shot', 141.2, 0], [1, -28, 36, 4, 42, 'straight_drive', 136.0, 0], [0, 6, -8, 0, 12, 'defensive', 142.5, 0]],
        [[0, 10, 10, 2, 15, 'defensive', 140.1, 0], [1, 35, -30, -8, 45, 'cover_drive', 135.0, 0], [2, -48, -14, 12, 38, 'sweep', 98.0, 0], [0, -5, -18, 0, 44, 'defensive', 137.6, 0], [0, 8, -22, 4, 32, 'defensive', 139.0, 0], [0, -12, -10, -2, 24, 'defensive', 138.0, 0]],
    ]);

    $s2 = $seedInnings($inn2Id, $p2, $p1, $p1, $p2Name, $p1Name, [
        [[4, -76, -54, -14, 30, 'cover_drive', 134.6, 0], [6, 62, -78, 12, 74, 'pull_shot', 138.9, 0], [1, 28, 22, 4, 46, 'flick', 132.0, 0], [2, -32, 42, -6, 38, 'straight_drive', 135.2, 0], [0, 12, -12, 0, 16, 'defensive', 141.0, 0], [4, 88, 10, 16, 58, 'cut_shot', 136.1, 0]],
        [[1, 30, -24, 6, 40, 'flick', 133.5, 0], [0, -18, -26, 2, 14, 'edge', 139.4, 1], [6, -14, -95, -4, 22, 'helicopter', 130.8, 0], [2, 48, 30, 8, 48, 'straight_drive', 134.2, 0], [1, -34, -12, -10, 52, 'sweep', 95.0, 0], [4, -82, 46, -14, 66, 'hook_shot', 140.0, 0]],
        [[1, 22, -32, 4, 44, 'cover_drive', 135.8, 0], [2, 44, -22, 10, 36, 'flick', 132.7, 0], [1, -26, 28, -4, 48, 'straight_drive', 134.0, 0], [0, 6, -14, 0, 20, 'defensive', 137.4, 0], [0, -8, -10, -2, 30, 'defensive', 138.8, 0], [0, 12, -16, 2, 26, 'defensive', 136.2, 0]],
    ]);

    $stIns = $pdo->prepare(
        'INSERT INTO innings_state (innings_id, organization_id, match_id, total_runs, wickets_lost, legal_balls, extras_total, wides, no_balls, byes, leg_byes, penalties, fours, sixes, striker_player_id, non_striker_player_id, current_bowler_player_id, free_hit_pending, last_event_seq, state_version)
         VALUES (:iid, :org_id, :mid, :r, :w, :lb, 0, 0, 0, 0, 0, 0, :f4, :f6, :str, :nstr, :bwl, 0, :lb2, 24)'
    );
    $stIns->execute([':iid' => $inn1Id, ':org_id' => $orgId, ':mid' => $matchId, ':r' => $s1['runs'], ':w' => $s1['wkts'], ':lb' => $s1['legal'], ':f4' => $s1['fours'], ':f6' => $s1['sixes'], ':str' => $p1, ':nstr' => $p2, ':bwl' => $p2, ':lb2' => $s1['legal']]);
    $stIns->execute([':iid' => $inn2Id, ':org_id' => $orgId, ':mid' => $matchId, ':r' => $s2['runs'], ':w' => $s2['wkts'], ':lb' => $s2['legal'], ':f4' => $s2['fours'], ':f6' => $s2['sixes'], ':str' => $p2, ':nstr' => $p1, ':bwl' => $p1, ':lb2' => $s2['legal']]);

    // Update target on innings 2 to real score + 1
    $pdo->prepare('UPDATE match_innings SET target_runs = :t WHERE id = :iid')->execute([':t' => $s1['runs'] + 1, ':iid' => $inn2Id]);

    // Seed player_match_statistics for /mvp & /compare
    $pmsIns = $pdo->prepare(
        'INSERT INTO player_match_statistics (uuid, organization_id, tournament_id, match_id, innings_id, team_id, player_id, batting_position, runs_scored, balls_faced, fours_hit, sixes_hit, is_out, dismissal_summary, legal_balls_bowled, maidens_bowled, runs_conceded, wickets_credited, catches_taken)
         VALUES (:uuid, :org_id, :tid, :mid, :iid, :team, :pid, 1, :runs, :balls, :f4, :f6, :out, :sum, :lb, :md, :rc, :wk, :cat)'
    );
    $pmsIns->execute([':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':tid' => $tournId, ':mid' => $matchId, ':iid' => $inn1Id, ':team' => $teamAId, ':pid' => $p1, ':runs' => $s1['runs'], ':balls' => $s1['legal'], ':f4' => $s1['fours'], ':f6' => $s1['sixes'], ':out' => 1, ':sum' => "c Fielder b {$p2Name}", ':lb' => $s2['legal'], ':md' => 0, ':rc' => $s2['runs'], ':wk' => 1, ':cat' => 1]);
    $pmsIns->execute([':uuid' => Phase15Helper::buildUuidV4(), ':org_id' => $orgId, ':tid' => $tournId, ':mid' => $matchId, ':iid' => $inn2Id, ':team' => $teamBId, ':pid' => $p2, ':runs' => $s2['runs'], ':balls' => $s2['legal'], ':f4' => $s2['fours'], ':f6' => $s2['sixes'], ':out' => 0, ':sum' => 'not out', ':lb' => $s1['legal'], ':md' => 0, ':rc' => $s1['runs'], ':wk' => 1, ':cat' => 0]);

    // Seed 1 DRS review & 1 Impact Player Sub
    $pdo->prepare('INSERT INTO match_drs_reviews (uuid, organization_id, match_id, team_id, review_type, decision, over_label, created_by_user_id) VALUES (?, ?, ?, ?, "lbw", "lost", "1.4", ?)')->execute([Phase15Helper::buildUuidV4(), $orgId, $matchId, $teamBId, $userId]);
    $pdo->prepare('UPDATE matches SET drs_left_team_b = 1, powerplay_overs = 6, max_overs_per_bowler = 4 WHERE id = ?')->execute([$matchId]);
    $pdo->prepare('INSERT INTO match_substitutions (uuid, organization_id, match_id, team_id, sub_type, player_out_id, player_in_id, reason, created_by_user_id) VALUES (?, ?, ?, ?, "impact_player", ?, ?, "Tactical batting boost", ?)')->execute([Phase15Helper::buildUuidV4(), $orgId, $matchId, $teamBId, $p1, $p2, $userId]);

    echo "Seeded 42 real ball_events (Wagon Wheel + Pitch Map + Speed + Commentary), stats, DRS & Impact Sub.\n";
} else {
    echo "ball_events already seeded ({$beCount} rows).\n";
}

// 3. Seed Demo Auction Room if empty
$aucCount = (int) $pdo->query("SELECT COUNT(*) FROM player_auctions WHERE organization_id = {$orgId}")->fetchColumn();
if ($aucCount === 0) {
    $aUuid = Phase15Helper::buildUuidV4();
    $tok = 'hka_' . bin2hex(random_bytes(10));
    $pdo->prepare('INSERT INTO player_auctions (uuid, organization_id, tournament_id, title, public_token, default_purse, bid_step, status) VALUES (?, ?, ?, ?, ?, 100000, 5000, "live")')
        ->execute([$aUuid, $orgId, $tournId, 'HK Premier Auction 2026', $tok]);
    $aid = (int) $pdo->lastInsertId();
    foreach ([['Runija Royals', 'RR', '#0b1f4d'], ['Ujjain Warriors', 'UW', '#ea580c'], ['Malwa Kings', 'MK', '#10b981'], ['Indore Titans', 'IT', '#0284c7']] as $tm) {
        $pdo->prepare('INSERT INTO auction_teams (auction_id, organization_id, team_name, short_name, color_hex, purse_total) VALUES (?, ?, ?, ?, ?, 100000)')
            ->execute([$aid, $orgId, $tm[0], $tm[1], $tm[2]]);
    }
    $firstTid = (int) $pdo->query("SELECT id FROM auction_teams WHERE auction_id = {$aid} LIMIT 1")->fetchColumn();
    foreach ([['Aarav Sharma', 'All-Rounder', 15000], ['Rohit Verma', 'Batter', 12000], ['Vikas Patel', 'Bowler', 10000], ['Karan Joshi', 'Wicketkeeper', 8000]] as $idx => $pl) {
        $pdo->prepare('INSERT INTO auction_players (auction_id, organization_id, player_name, role_label, base_price, status, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$aid, $orgId, $pl[0], $pl[1], $pl[2], $idx === 0 ? 'live' : 'pending', $idx + 1]);
        if ($idx === 0) {
            $livePid = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE player_auctions SET current_player_id = ?, current_bid = 25000, current_team_id = ? WHERE id = ?')->execute([$livePid, $firstTid, $aid]);
        }
    }
    echo "Seeded live Auction Room (token: {$tok}).\n";
}

echo "IPL DEMO SEED COMPLETE!\n";
