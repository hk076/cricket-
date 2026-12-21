<?php

declare(strict_types=1);

use App\Services\Scoring\DeliveryValidator;
use App\Services\Scoring\MatchResultCalculator;
use App\Services\Scoring\RunAndExtraCalculator;
use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Scoring\WicketValidator;

// ---------------------------------------------------------------------------
// 1. Normal Runs (dot, 1, 2, 3, 4 boundary, 6 boundary)
// ---------------------------------------------------------------------------
$dot = RunAndExtraCalculator::calculate('none', 0, 0, 0, false, false);
assertSame(1, $dot['is_legal_delivery'], 'Dot ball is legal');
assertSame(0, $dot['total_runs'], 'Dot ball adds 0 runs');
assertSame(true, $dot['counts_as_ball_faced'], 'Dot ball counts as ball faced');
assertSame(0, $dot['runs_conceded_by_bowler'], 'Dot ball concedes 0 bowler runs');

foreach ([1, 2, 3] as $r) {
    $run = RunAndExtraCalculator::calculate('none', $r, 0, 0, false, false);
    assertSame($r, $run['runs_batter'], "Normal {$r} credits batter");
    assertSame($r, $run['total_runs'], "Normal {$r} totals {$r}");
    assertSame($r, $run['runs_conceded_by_bowler'], "Normal {$r} charges bowler");
    assertSame($r, $run['runs_for_strike_swap'], "Normal {$r} strike swap basis");
}

$four = RunAndExtraCalculator::calculate('none', 4, 0, 0, true, false);
assertSame(1, $four['is_boundary_four'], 'Boundary 4 sets is_boundary_four');
assertSame(0, $four['is_boundary_six'], 'Boundary 4 leaves is_boundary_six = 0');

$six = RunAndExtraCalculator::calculate('none', 6, 0, 0, true, false);
assertSame(1, $six['is_boundary_six'], 'Boundary 6 sets is_boundary_six');
assertSame(0, $six['is_boundary_four'], 'Boundary 6 leaves is_boundary_four = 0');

$ranFour = RunAndExtraCalculator::calculate('none', 4, 0, 0, false, false);
assertSame(0, $ranFour['is_boundary_four'], 'All-run 4 does not set boundary flag');

// ---------------------------------------------------------------------------
// 2. Wide (base wide penalty + extra runs ran + strike swap + illegal ball)
// ---------------------------------------------------------------------------
$wd = RunAndExtraCalculator::calculate('wide', 0, 0, 0, false, false, ['wide_runs' => 1]);
assertSame(0, $wd['is_legal_delivery'], 'Wide is NOT legal');
assertSame(false, $wd['counts_as_ball_faced'], 'Wide does NOT count as ball faced');
assertSame(1, $wd['total_runs'], 'Plain wide totals 1');
assertSame(1, $wd['wide_runs_bucket'], 'Plain wide goes to wide bucket');
assertSame(1, $wd['runs_conceded_by_bowler'], 'Wide charges bowler');
assertSame(0, $wd['runs_for_strike_swap'], 'Plain wide does NOT rotate strike');

$wdPlus1 = RunAndExtraCalculator::calculate('wide', 0, 1, 0, false, false, ['wide_runs' => 1]);
assertSame(2, $wdPlus1['total_runs'], 'Wide + 1 run totals 2');
assertSame(1, $wdPlus1['runs_for_strike_swap'], 'Wide + 1 run rotates strike (odd extra run)');
assertSame(2, $wdPlus1['runs_conceded_by_bowler'], 'Wide + 1 charges bowler 2');

$wdPlus2 = RunAndExtraCalculator::calculate('wide', 0, 2, 0, false, false, ['wide_runs' => 1]);
assertSame(3, $wdPlus2['total_runs'], 'Wide + 2 runs totals 3');
assertSame(2, $wdPlus2['runs_for_strike_swap'], 'Wide + 2 runs does NOT swap strike (even extra runs)');

// Custom tournament wide penalty (e.g. 2 runs)
$wdCustom = RunAndExtraCalculator::calculate('wide', 0, 0, 0, false, false, ['wide_runs' => 2]);
assertSame(2, $wdCustom['total_runs'], 'Custom 2-run wide rule honored');

// ---------------------------------------------------------------------------
// 3. No Ball (base NB + batter hit 4 + boundary + Free Hit armed)
// ---------------------------------------------------------------------------
$nb4 = RunAndExtraCalculator::calculate('no_ball', 4, 0, 0, true, false, ['no_ball_runs' => 1, 'free_hit_on_no_ball' => 1]);
assertSame(0, $nb4['is_legal_delivery'], 'No Ball is NOT legal');
assertSame(true, $nb4['counts_as_ball_faced'], 'No Ball counts as ball faced');
assertSame(4, $nb4['runs_batter'], 'No Ball credits batter 4 runs off the bat');
assertSame(1, $nb4['no_ball_runs_bucket'], 'No Ball penalty enters NB bucket');
assertSame(5, $nb4['total_runs'], 'No Ball + 4 totals 5');
assertSame(5, $nb4['runs_conceded_by_bowler'], 'No Ball + 4 charges bowler 5');
assertSame(1, $nb4['is_boundary_four'], '4 off No Ball sets boundary flag');
assertSame(1, $nb4['free_hit_next'], 'No Ball arms Free Hit when enabled');

$nbNoFh = RunAndExtraCalculator::calculate('no_ball', 0, 0, 0, false, false, ['no_ball_runs' => 1, 'free_hit_on_no_ball' => 0]);
assertSame(0, $nbNoFh['free_hit_next'], 'No Ball does not arm Free Hit when disabled in tournament rules');

// ---------------------------------------------------------------------------
// 4. Free Hit carryover on Wide / No Ball; cleared on legal delivery
// ---------------------------------------------------------------------------
$fhAfterWide = RunAndExtraCalculator::calculate('wide', 0, 0, 0, false, true);
assertSame(1, $fhAfterWide['is_free_hit_ball'], 'Marks wide ball during free hit');
assertSame(1, $fhAfterWide['free_hit_next'], 'Free Hit carries over after Wide');

$fhAfterNb = RunAndExtraCalculator::calculate('no_ball', 1, 0, 0, false, true);
assertSame(1, $fhAfterNb['free_hit_next'], 'Free Hit carries over after another No Ball');

$fhAfterLegal = RunAndExtraCalculator::calculate('none', 2, 0, 0, false, true);
assertSame(1, $fhAfterLegal['is_free_hit_ball'], 'Marks legal delivery as free hit ball');
assertSame(0, $fhAfterLegal['free_hit_next'], 'Free Hit clears after legal delivery');

$fhAfterBye = RunAndExtraCalculator::calculate('bye', 0, 1, 0, false, true);
assertSame(0, $fhAfterBye['free_hit_next'], 'Free Hit clears after legal bye delivery');

// ---------------------------------------------------------------------------
// 5. Free Hit wicket exclusions (rejects bowler dismissals, allows run_out)
// ---------------------------------------------------------------------------
foreach (['bowled', 'caught', 'caught_and_bowled', 'lbw', 'stumped', 'hit_wicket'] as $blocked) {
    $res = WicketValidator::validate(['dismissal_type' => $blocked, 'dismissed_player_id' => 101], 'none', true, 101, 102, 201);
    assertSame(false, $res['ok'], "Free Hit rejects {$blocked}");
}
$fhRo = WicketValidator::validate(['dismissal_type' => 'run_out', 'dismissed_player_id' => 102, 'fielder_player_id' => 205], 'none', true, 101, 102, 201);
assertSame(true, $fhRo['ok'], 'Free Hit allows run_out on non-striker');
assertSame(0, $fhRo['normalized']['bowler_credited'], 'Run out on Free Hit is not bowler credited');

// ---------------------------------------------------------------------------
// 6. No Ball wicket exclusions
// ---------------------------------------------------------------------------
foreach (['bowled', 'caught', 'caught_and_bowled', 'lbw', 'stumped', 'hit_wicket'] as $blocked) {
    $res = WicketValidator::validate(['dismissal_type' => $blocked, 'dismissed_player_id' => 101], 'no_ball', false, 101, 102, 201);
    assertSame(false, $res['ok'], "No Ball rejects {$blocked}");
}
assertSame(true, WicketValidator::validate(['dismissal_type' => 'run_out', 'dismissed_player_id' => 101], 'no_ball', false, 101, 102, 201)['ok'], 'No Ball allows run_out');
assertSame(true, WicketValidator::validate(['dismissal_type' => 'obstructing_field', 'dismissed_player_id' => 101], 'no_ball', false, 101, 102, 201)['ok'], 'No Ball allows obstructing_field');

// ---------------------------------------------------------------------------
// 7. Bye & Leg Bye
// ---------------------------------------------------------------------------
$bye = RunAndExtraCalculator::calculate('bye', 0, 2, 0, false, false);
assertSame(1, $bye['is_legal_delivery'], 'Bye is legal');
assertSame(0, $bye['runs_batter'], 'Bye credits 0 batter runs');
assertSame(2, $bye['bye_runs_bucket'], 'Bye enters bye bucket');
assertSame(0, $bye['runs_conceded_by_bowler'], 'Bye charges 0 bowler runs');
assertSame(true, $bye['counts_as_ball_faced'], 'Bye counts as ball faced');

$lb = RunAndExtraCalculator::calculate('leg_bye', 0, 1, 0, false, false);
assertSame(1, $lb['is_legal_delivery'], 'Leg bye is legal');
assertSame(0, $lb['runs_batter'], 'Leg bye credits 0 batter runs');
assertSame(1, $lb['leg_bye_runs_bucket'], 'Leg bye enters leg_bye bucket');
assertSame(0, $lb['runs_conceded_by_bowler'], 'Leg bye charges 0 bowler runs');
assertSame(1, $lb['runs_for_strike_swap'], '1 Leg bye swaps strike');

// ---------------------------------------------------------------------------
// 8. Penalty Runs
// ---------------------------------------------------------------------------
$pen = RunAndExtraCalculator::calculate('penalty', 0, 0, 5, false, false);
assertSame(0, $pen['is_legal_delivery'], 'Penalty is NOT legal');
assertSame(5, $pen['total_runs'], 'Penalty adds 5 runs');
assertSame(5, $pen['penalty_runs_bucket'], 'Penalty enters penalty bucket');
assertSame(0, $pen['runs_for_strike_swap'], 'Penalty does NOT swap strike');
assertSame(0, $pen['runs_conceded_by_bowler'], 'Penalty charges 0 bowler runs');
assertSame(false, $pen['counts_as_ball_faced'], 'Penalty does NOT count as ball faced');

// ---------------------------------------------------------------------------
// 9. All 12 Dismissal Types — Bowler Credit Rules
// ---------------------------------------------------------------------------
$expectedCredits = [
    'bowled'            => true,
    'caught'            => true,
    'caught_and_bowled' => true,
    'lbw'               => true,
    'stumped'           => true,
    'hit_wicket'        => true,
    'run_out'           => false,
    'retired_hurt'      => false,
    'retired_out'       => false,
    'obstructing_field' => false,
    'hit_ball_twice'    => false,
    'timed_out'         => false,
];
foreach ($expectedCredits as $dtype => $credited) {
    assertSame($credited, WicketValidator::isBowlerCredited($dtype), "Bowler credit rule for {$dtype}");
}

// ---------------------------------------------------------------------------
// 10. retired_hurt vs retired_out team wicket count
// ---------------------------------------------------------------------------
assertSame(false, WicketValidator::countsAsTeamWicket('retired_hurt'), 'retired_hurt does NOT increment team wickets');
assertSame(true, WicketValidator::countsAsTeamWicket('retired_out'), 'retired_out increments team wickets');

// ---------------------------------------------------------------------------
// 11. Unusual Dismissals (Wide+Stumped, Wide+RunOut, C&B, Hit Ball Twice, Obstructing, Timed Out)
// ---------------------------------------------------------------------------
$wdStumped = WicketValidator::validate(['dismissal_type' => 'stumped', 'dismissed_player_id' => 101, 'fielder_player_id' => 202], 'wide', false, 101, 102, 201);
assertSame(true, $wdStumped['ok'], 'Wide + Stumped allowed');
assertSame(1, $wdStumped['normalized']['bowler_credited'], 'Wide + Stumped credits bowler');

$wdRoNs = WicketValidator::validate(['dismissal_type' => 'run_out', 'dismissed_player_id' => 102, 'fielder_player_id' => 202], 'wide', false, 101, 102, 201);
assertSame(true, $wdRoNs['ok'], 'Wide + Run Out non-striker allowed');

$wdBowled = WicketValidator::validate(['dismissal_type' => 'bowled', 'dismissed_player_id' => 101], 'wide', false, 101, 102, 201);
assertSame(false, $wdBowled['ok'], 'Wide + Bowled rejected');

$cnb = WicketValidator::validate(['dismissal_type' => 'caught_and_bowled', 'dismissed_player_id' => 101], 'none', false, 101, 102, 201);
assertSame(true, $cnb['ok'], 'Caught & Bowled allowed');
assertSame(201, $cnb['normalized']['fielder_player_id'], 'Caught & Bowled auto-sets fielder_player_id = bowler_id');

foreach (['hit_ball_twice', 'obstructing_field', 'timed_out'] as $rare) {
    $r = WicketValidator::validate(['dismissal_type' => $rare, 'dismissed_player_id' => 101], 'none', false, 101, 102, 201);
    assertSame(true, $r['ok'], "Rare dismissal {$rare} accepted");
    assertSame(0, $r['normalized']['bowler_credited'], "Rare dismissal {$rare} not bowler credited");
}

$nsBowled = WicketValidator::validate(['dismissal_type' => 'bowled', 'dismissed_player_id' => 102], 'none', false, 101, 102, 201);
assertSame(false, $nsBowled['ok'], 'Non-striker cannot be bowled');

// ---------------------------------------------------------------------------
// 12. Strike Rotation (odd/even, ball 6 double swap, ball 6 dot, run-out crossing)
// ---------------------------------------------------------------------------
$rotOdd = StrikeAndOverCalculator::rotateStrike(101, 102, 1, false);
assertSame(102, $rotOdd['striker_id'], 'Odd run swaps striker');
assertSame(101, $rotOdd['non_striker_id'], 'Odd run swaps non-striker');

$rotEven = StrikeAndOverCalculator::rotateStrike(101, 102, 2, false);
assertSame(101, $rotEven['striker_id'], 'Even run keeps striker');

$rotBall6Odd = StrikeAndOverCalculator::rotateStrike(101, 102, 1, true);
assertSame(101, $rotBall6Odd['striker_id'], '1 run on ball 6 (double swap) keeps original striker on strike');

$rotBall6Dot = StrikeAndOverCalculator::rotateStrike(101, 102, 0, true);
assertSame(102, $rotBall6Dot['striker_id'], 'Dot ball on ball 6 rotates strike to non-striker');

$rotWktCross = StrikeAndOverCalculator::rotateStrike(101, 102, 0, false, 101, 103, true);
assertSame(102, $rotWktCross['striker_id'], 'Run-out crossing override puts surviving batter on strike');
assertSame(103, $rotWktCross['non_striker_id'], 'Run-out crossing override puts incoming batter at non-striker');

// ---------------------------------------------------------------------------
// 13. Integer Legal Balls & Over Formatting (zero floats)
// ---------------------------------------------------------------------------
assertSame('0.0', StrikeAndOverCalculator::formatOvers(0, 6), '0 legal balls => 0.0');
assertSame('0.5', StrikeAndOverCalculator::formatOvers(5, 6), '5 legal balls => 0.5');
assertSame('1.0', StrikeAndOverCalculator::formatOvers(6, 6), '6 legal balls => 1.0');
assertSame('1.5', StrikeAndOverCalculator::formatOvers(11, 6), '11 legal balls => 1.5');
assertSame(12.0, StrikeAndOverCalculator::calculateRunRate(12, 6, 6), '12 runs in 6 legal balls => 12.00 RR');

$coord6 = StrikeAndOverCalculator::computeBallCoordinates(5, 1, 6);
assertSame(6, $coord6['legal_ball_number'], '6th legal ball coordinate');
assertSame(0, $coord6['over_number'], '6th legal ball belongs to over index 0');
assertSame(6, $coord6['ball_in_over'], '6th legal ball is ball 6 in over');
assertSame(true, $coord6['over_completed'], '6th legal ball marks over_completed');

$coordWide = StrikeAndOverCalculator::computeBallCoordinates(5, 0, 6);
assertSame(5, $coordWide['legal_ball_number'], 'Wide keeps legal ball count unchanged');
assertSame(false, $coordWide['over_completed'], 'Wide never completes over');

// ---------------------------------------------------------------------------
// 14 & 15. Full ScorecardRebuilder Reconstruction + Reversed Event Exclusion
// ---------------------------------------------------------------------------
$names = [101 => 'A. opener', 102 => 'B. partner', 103 => 'C. three', 201 => 'X. fast', 202 => 'Y. spin', 203 => 'Z. keeper'];
$rawEvents = [
    ['id' => 1, 'uuid' => 'e1', 'event_seq' => 1, 'over_number' => 0, 'ball_in_over' => 1, 'striker_player_id' => 101, 'non_striker_player_id' => 102, 'bowler_player_id' => 201, 'is_legal_delivery' => 1, 'runs_batter' => 4, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 4, 'extra_type' => 'none', 'is_boundary_four' => 1, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 2, 'uuid' => 'e2', 'event_seq' => 2, 'over_number' => 0, 'ball_in_over' => 1, 'striker_player_id' => 101, 'non_striker_player_id' => 102, 'bowler_player_id' => 201, 'is_legal_delivery' => 0, 'runs_batter' => 0, 'runs_extra' => 1, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'wide', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 3, 'uuid' => 'e3', 'event_seq' => 3, 'over_number' => 0, 'ball_in_over' => 2, 'striker_player_id' => 101, 'non_striker_player_id' => 102, 'bowler_player_id' => 201, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 0, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 4, 'uuid' => 'e4', 'event_seq' => 4, 'over_number' => 0, 'ball_in_over' => 3, 'striker_player_id' => 103, 'non_striker_player_id' => 102, 'bowler_player_id' => 201, 'is_legal_delivery' => 1, 'runs_batter' => 6, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 6, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 1, 'is_reversed' => 1], // Reversed event!
    ['id' => 5, 'uuid' => 'e5', 'event_seq' => 5, 'over_number' => 0, 'ball_in_over' => 3, 'striker_player_id' => 103, 'non_striker_player_id' => 102, 'bowler_player_id' => 201, 'is_legal_delivery' => 1, 'runs_batter' => 1, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 6, 'uuid' => 'e6', 'event_seq' => 6, 'over_number' => 0, 'ball_in_over' => 4, 'striker_player_id' => 102, 'non_striker_player_id' => 103, 'bowler_player_id' => 201, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => 1, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'leg_bye', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
];
$rawDismissals = [
    3 => [
        ['dismissal_type' => 'caught', 'dismissed_player_id' => 101, 'fielder_player_id' => 203, 'assistant_fielder_player_id' => null, 'bowler_credited' => 1],
    ],
];
$rebuilt = ScorecardRebuilder::rebuild($rawEvents, $rawDismissals, 6, $names);
assertSame(7, $rebuilt['state']['total_runs'], 'Rebuilt total runs excludes reversed 6 (4+1+0+1+1 = 7)');
assertSame(1, $rebuilt['state']['wickets_lost'], 'Rebuilt wickets lost = 1');
assertSame(4, $rebuilt['state']['legal_balls'], 'Rebuilt legal balls = 4 (wide + reversed ball excluded)');
assertSame('0.4', $rebuilt['state']['overs_text'], 'Rebuilt overs text = 0.4');
assertSame(1, $rebuilt['state']['wides'], 'Rebuilt wides = 1');
assertSame(1, $rebuilt['state']['leg_byes'], 'Rebuilt leg byes = 1');
assertSame(1, $rebuilt['state']['fours'], 'Rebuilt fours = 1');
assertSame(0, $rebuilt['state']['sixes'], 'Reversed six excluded from sixes total');
assertSame(1, $rebuilt['bowling'][0]['wickets_credited'], 'Bowler credited 1 caught wicket');
assertSame(6, $rebuilt['bowling'][0]['runs_conceded'], 'Bowler conceded excludes leg bye (4+1+0+1 = 6)');
assertSame(1, $rebuilt['fielding'][203]['catches_taken'], 'Fielder credited 1 catch');
assertSame(1, count($rebuilt['fall_of_wickets']), 'Fall of wickets has 1 entry');

// Verify maiden over detection (6 legal dot balls + 1 leg bye = still a maiden for bowler!)
$maidenEvents = [];
for ($i = 1; $i <= 6; $i++) {
    $maidenEvents[] = ['id' => 100 + $i, 'uuid' => "m{$i}", 'event_seq' => $i, 'over_number' => 1, 'ball_in_over' => $i, 'striker_player_id' => 102, 'non_striker_player_id' => 103, 'bowler_player_id' => 202, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => $i === 3 ? 1 : 0, 'runs_penalty' => 0, 'total_runs' => $i === 3 ? 1 : 0, 'extra_type' => $i === 3 ? 'leg_bye' : 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0];
}
$maidenRebuilt = ScorecardRebuilder::rebuild($maidenEvents, [], 6, $names);
assertSame(1, $maidenRebuilt['bowling'][0]['maidens_bowled'], 'Over with only a leg-bye counts as a maiden for the bowler');

// ---------------------------------------------------------------------------
// 16. Match Result Calculation (runs, wickets, tie, Super Over)
// ---------------------------------------------------------------------------
assertSame(true, MatchResultCalculator::shouldEndInnings(120, 10, 80, 120, 10, null), 'Innings ends on 10 wickets');
assertSame(true, MatchResultCalculator::shouldEndInnings(15, 2, 3, 6, 2, null), 'Super Over ends on 2 wickets');
assertSame(true, MatchResultCalculator::shouldEndInnings(100, 3, 120, 120, 10, null), 'Innings ends on max legal balls');
assertSame(true, MatchResultCalculator::shouldEndInnings(151, 4, 90, 120, 10, 151), 'Chase ends immediately upon reaching target');

$winRuns = MatchResultCalculator::computeResult(1, 'Alpha', 180, 2, 'Beta', 165, 8, 10, false);
assertSame('completed', $winRuns['status'], 'Win by runs status completed');
assertSame(1, $winRuns['winner_team_id'], 'Win by runs winner team 1');
assertSame(15, $winRuns['win_margin_runs'], 'Win margin is 15 runs');
assertSame('Alpha won by 15 runs', $winRuns['result_summary'], 'Exact win-by-runs summary');

$winWkts = MatchResultCalculator::computeResult(1, 'Alpha', 150, 2, 'Beta', 151, 4, 10, false);
assertSame(2, $winWkts['winner_team_id'], 'Win by wickets winner team 2');
assertSame(6, $winWkts['win_margin_wickets'], 'Win margin is 6 wickets');
assertSame('Beta won by 6 wickets', $winWkts['result_summary'], 'Exact win-by-wickets summary');

$tied = MatchResultCalculator::computeResult(1, 'Alpha', 150, 2, 'Beta', 150, 10, 10, false);
assertSame('tied', $tied['status'], 'Equal scores produce tied status');
assertSame(null, $tied['winner_team_id'], 'Tied match has null winner');

$soWin = MatchResultCalculator::computeResult(1, 'Alpha', 12, 2, 'Beta', 13, 1, 2, true);
assertSame('Beta won by 1 wicket (Super Over)', $soWin['result_summary'], 'Super Over result summary includes suffix & 2-wicket cap');

// ---------------------------------------------------------------------------
// 17. DeliveryValidator Edge Cases
// ---------------------------------------------------------------------------
assertSame(false, DeliveryValidator::validate(['idempotency_key' => 'k1'], 101, 101, 201)['ok'], 'Rejects striker === non-striker');
assertSame(false, DeliveryValidator::validate(['idempotency_key' => 'k2', 'runs_batter' => -1], 101, 102, 201)['ok'], 'Rejects negative batter runs');
assertSame(false, DeliveryValidator::validate(['idempotency_key' => 'k3', 'extra_type' => 'invalid'], 101, 102, 201)['ok'], 'Rejects invalid extra_type');
assertSame(false, DeliveryValidator::validate(['idempotency_key' => ''], 101, 102, 201)['ok'], 'Rejects missing idempotency_key');
assertSame(false, DeliveryValidator::validate(['idempotency_key' => 'k4', 'extra_type' => 'wide', 'runs_batter' => 1], 101, 102, 201)['ok'], 'Rejects batter runs on a wide');
assertSame(false, DeliveryValidator::validate(['idempotency_key' => 'k5'], 101, 102, 201, 201, true)['ok'], 'Rejects same bowler bowling consecutive overs');
assertSame(true, DeliveryValidator::validate(['idempotency_key' => 'k6'], 101, 102, 202, 201, true)['ok'], 'Allows different bowler on new over');
assertSame('W+Wd', ScorecardRebuilder::formatBallBadge('wide', 0, 1, 0, true), 'Ball badge formats wide + wicket');
assertSame('2+Nb', ScorecardRebuilder::formatBallBadge('no_ball', 2, 1, 0, false), 'Ball badge formats runs + no-ball');
assertSame('•', ScorecardRebuilder::formatBallBadge('none', 0, 0, 0, false), 'Ball badge formats dot ball');
