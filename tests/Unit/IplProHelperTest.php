<?php

declare(strict_types=1);

use App\Services\DlsCalculator;
use App\Services\IplProHelper;

// 1. IPL MVP / Fantasy Points Engine
$mvp = IplProHelper::calculateMvpPoints([
    'runs_scored' => 54, 'balls_faced' => 30, 'fours_hit' => 5, 'sixes_hit' => 3,
    'wickets_credited' => 2, 'maidens_bowled' => 0, 'runs_conceded' => 12, 'legal_balls_bowled' => 12,
    'catches_taken' => 1, 'stumpings_made' => 0, 'run_outs_direct' => 0, 'run_outs_assisted' => 0,
]);
// Bat: 54 + 5 + 6 + 8 (50 bonus) + 6 (SR 180) = 79 | Bowl: 50 + 2 (eco 6.0 -> wait 6.0 is <7 = +2) = 52 | Field: 8 => 139.0
assertSame(139.0, $mvp, 'Calculates exact IPL MVP / Fantasy points for all-rounder');

// 2. Powerplay & Bowler Over Cap
$pp1 = IplProHelper::detectPowerplay(0, 6);
assertTrue($pp1['is_powerplay'] && $pp1['max_fielders_outside'] === 2, 'Over 1 is inside P1 powerplay');
$pp2 = IplProHelper::detectPowerplay(7, 6);
assertTrue(!$pp2['is_powerplay'] && $pp2['max_fielders_outside'] === 5, 'Over 8 is open field');
assertTrue(IplProHelper::isBowlerOverCapReached(24, 4, 6), 'T20 bowler cap reached at 24 balls (4 overs)');
assertTrue(!IplProHelper::isBowlerOverCapReached(18, 4, 6), 'T20 bowler allowed to bowl at 3 overs');

// 3. Over-Rate Penalty Status
$rate = IplProHelper::calculateOverRateStatus(48, 60, 20);
assertTrue($rate['penalty_active'], 'Flags slow over-rate penalty when significantly behind expected overs');

// 4. Rich Auto-Commentary & Broadcast Alert Triggers
$cmt = IplProHelper::generateRichCommentary(['runs_batter' => 6, 'is_boundary_six' => 1, 'shot_type' => 'pull_shot', 'ball_speed_kmph' => 141.2], 'Rohit', 'Starc');
assertTrue(str_contains($cmt, 'SIX!!') && str_contains($cmt, 'Pull Shot') && str_contains($cmt, '141.2'), 'Rich commentary includes shot type & speed');

$al50 = IplProHelper::detectBroadcastAlert(['runs_batter' => 4, 'is_boundary_four' => 1], 52, 0);
assertSame('fifty', $al50['kind'] ?? '', 'Detects half-century celebration alert');
$alHt = IplProHelper::detectBroadcastAlert(['is_wicket' => 1], 0, 3);
assertSame('hat_trick', $alHt['kind'] ?? '', 'Detects hat-trick alert on 3 consecutive wickets');

// 5. Win Probability Curve & Form Strip
$curve = IplProHelper::buildWinProbabilityCurve([['over' => 1, 'runs' => 14, 'wickets' => 0], ['over' => 2, 'runs' => 30, 'wickets' => 0]], 160, 20);
assertSame(3, count($curve), 'Win prob curve includes initial 50% + 2 overs');
assertTrue($curve[2]['win_prob_chase'] >= $curve[0]['win_prob_chase'], 'Fast start raises chase win probability');
assertSame(['W', 'L', 'T'], IplProHelper::buildFormStrip(['w', 'invalid', 'l', 't'], 5), 'Form strip normalizes & filters valid outcomes');

// 6. DLS v2 Multi-Stop Target Calculator (Team 1 + 2nd Team 2 Stop)
$dlsSingle = DlsCalculator::calculateRevisedTarget(180, 20, 15, 1, 5.0);
assertTrue($dlsSingle['revised_target'] > 0 && $dlsSingle['revised_target'] < 181, 'DLS v2 backwards-compatible single stop');
$dlsMulti = DlsCalculator::calculateMultiStopTarget(
    180,
    20,
    [['overs_bowled' => 10.0, 'wickets_lost' => 2, 'overs_lost' => 2.0]],
    [['overs_bowled' => 5.0, 'wickets_lost' => 1, 'overs_lost' => 3.0], ['overs_bowled' => 10.0, 'wickets_lost' => 2, 'overs_lost' => 2.0]]
);
assertSame(15, $dlsMulti['t2_overs_available'], 'DLS v2 computes remaining Team 2 overs across 2 stops (20-3-2=15)');
assertTrue($dlsMulti['revised_target'] > 0 && $dlsMulti['r1'] < 100.0, 'DLS v2 adjusts R1 for Team 1 rain interruption');
