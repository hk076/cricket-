<?php

declare(strict_types=1);

use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Stats\LeaderboardCalculator;
use App\Services\Stats\OverSummaryCalculator;
use App\Services\Stats\PartnershipCalculator;
use App\Services\Stats\PointsAndNrrCalculator;

// ---------------------------------------------------------------------------
// 1. Batting totals, Bowling totals, Extras, Fall of Wickets, Partnerships & Over-by-Over
// ---------------------------------------------------------------------------
$names = [
    1 => 'Rohit A',
    2 => 'Virat B',
    3 => 'Gill C',
    4 => 'Hardik D',
    10 => 'Bumrah X',
    11 => 'Kuldeep Y',
    12 => 'Keeper Z',
];

$events = [
    // Over 1 (over_number = 0) — Bowler 10
    ['id' => 1, 'uuid' => 'e1', 'event_seq' => 1, 'over_number' => 0, 'ball_in_over' => 1, 'striker_player_id' => 1, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 4, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 4, 'extra_type' => 'none', 'is_boundary_four' => 1, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 2, 'uuid' => 'e2', 'event_seq' => 2, 'over_number' => 0, 'ball_in_over' => 1, 'striker_player_id' => 1, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 0, 'runs_batter' => 0, 'runs_extra' => 1, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'wide', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 3, 'uuid' => 'e3', 'event_seq' => 3, 'over_number' => 0, 'ball_in_over' => 2, 'striker_player_id' => 1, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 6, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 6, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 1, 'is_reversed' => 0],
    // Wicket #1: Player 1 caught by 12 off 10 on ball 3 (score 11/1 after 0.3)
    ['id' => 4, 'uuid' => 'e4', 'event_seq' => 4, 'over_number' => 0, 'ball_in_over' => 3, 'striker_player_id' => 1, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 0, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    // New partnership: Player 3 & Player 2
    ['id' => 5, 'uuid' => 'e5', 'event_seq' => 5, 'over_number' => 0, 'ball_in_over' => 4, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 2, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 2, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 6, 'uuid' => 'e6', 'event_seq' => 6, 'over_number' => 0, 'ball_in_over' => 5, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => 2, 'runs_penalty' => 0, 'total_runs' => 2, 'extra_type' => 'bye', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    ['id' => 7, 'uuid' => 'e7', 'event_seq' => 7, 'over_number' => 0, 'ball_in_over' => 6, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 10, 'is_legal_delivery' => 1, 'runs_batter' => 1, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
    // Over 2 (over_number = 1) — Bowler 11 (incomplete over: 2 legal balls)
    ['id' => 8, 'uuid' => 'e8', 'event_seq' => 8, 'over_number' => 1, 'ball_in_over' => 1, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 11, 'is_legal_delivery' => 1, 'runs_batter' => 4, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 4, 'extra_type' => 'none', 'is_boundary_four' => 1, 'is_boundary_six' => 0, 'is_reversed' => 0],
    // Reversed phantom six — must be excluded from every calculation!
    ['id' => 9, 'uuid' => 'e9', 'event_seq' => 9, 'over_number' => 1, 'ball_in_over' => 2, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 11, 'is_legal_delivery' => 1, 'runs_batter' => 6, 'runs_extra' => 0, 'runs_penalty' => 0, 'total_runs' => 6, 'extra_type' => 'none', 'is_boundary_four' => 0, 'is_boundary_six' => 1, 'is_reversed' => 1],
    ['id' => 10, 'uuid' => 'e10', 'event_seq' => 10, 'over_number' => 1, 'ball_in_over' => 2, 'striker_player_id' => 3, 'non_striker_player_id' => 2, 'bowler_player_id' => 11, 'is_legal_delivery' => 1, 'runs_batter' => 0, 'runs_extra' => 1, 'runs_penalty' => 0, 'total_runs' => 1, 'extra_type' => 'leg_bye', 'is_boundary_four' => 0, 'is_boundary_six' => 0, 'is_reversed' => 0],
];
$dismissals = [
    4 => [
        ['dismissal_type' => 'caught', 'dismissed_player_id' => 1, 'fielder_player_id' => 12, 'assistant_fielder_player_id' => null, 'bowler_credited' => 1],
    ],
];

$rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, 6, $names);
assertSame(21, $rebuilt['state']['total_runs'], 'Total runs from ball events = 21 (excludes reversed 6)');
assertSame(1, $rebuilt['state']['wickets_lost'], 'Total wickets = 1');
assertSame(8, $rebuilt['state']['legal_balls'], 'Total legal balls = 8');
assertSame('1.2', $rebuilt['state']['overs_text'], 'Overs formatted cleanly as 1.2');
assertSame(4, $rebuilt['state']['extras_total'], 'Extras total = 4 (1 wd + 2 b + 1 lb)');
assertSame(1, $rebuilt['state']['wides'], 'Wides = 1');
assertSame(2, $rebuilt['state']['byes'], 'Byes = 2');
assertSame(1, $rebuilt['state']['leg_byes'], 'Leg byes = 1');
assertSame(10, $rebuilt['batting'][0]['runs_scored'], 'Player 1 scored 10 runs');
assertSame(3, $rebuilt['batting'][0]['balls_faced'], 'Player 1 faced 3 legal balls (wide excluded)');
assertSame(14, $rebuilt['bowling'][0]['runs_conceded'], 'Bowler 10 conceded 14 (byes excluded)');
assertSame(1, $rebuilt['bowling'][0]['wickets_credited'], 'Bowler 10 took 1 wicket');
assertSame(4, $rebuilt['bowling'][1]['runs_conceded'], 'Bowler 11 conceded 4 (leg bye & reversed 6 excluded)');
assertSame(1, count($rebuilt['fall_of_wickets']), 'Fall of wickets has 1 entry');
assertSame(11, $rebuilt['fall_of_wickets'][0]['runs'], 'First wicket fell at 11 runs');
assertSame('0.3', $rebuilt['fall_of_wickets'][0]['overs'], 'First wicket fell at 0.3 overs');

// Partnerships
$partnerships = PartnershipCalculator::calculate($events, $dismissals, 6, $names);
assertSame(2, count($partnerships), 'Produces 2 partnerships (1 closed + 1 unbroken)');
assertSame(11, $partnerships[0]['total_runs'], '1st wicket stand = 11 runs');
assertSame(false, $partnerships[0]['is_unbroken'], '1st wicket stand is closed');
assertSame(10, $partnerships[1]['total_runs'], '2nd wicket unbroken stand = 10 runs (2+2b+1+4+1lb)');
assertSame(true, $partnerships[1]['is_unbroken'], '2nd wicket stand is unbroken');
assertSame(7, $partnerships[1]['runs_a'] + $partnerships[1]['runs_b'], 'Partner bat runs sum to 7 (2+1+4)');

// Over-by-over summary
$overs = OverSummaryCalculator::calculate($events, $dismissals, $names);
assertSame(2, count($overs), 'Produces 2 over summaries');
assertSame(16, $overs[0]['runs'], 'Over 1 runs = 16 (4+1wd+6+0w+2+2b+1)');
assertSame(1, $overs[0]['wickets'], 'Over 1 wickets = 1');
assertSame(5, $overs[1]['runs'], 'Over 2 runs = 5 (4+1lb; reversed 6 excluded)');
assertSame(21, $overs[1]['cumulative_runs'], 'Cumulative score after Over 2 = 21');
assertSame(2, count($overs[1]['balls']), 'Over 2 excludes reversed ball (2 badges)');

// ---------------------------------------------------------------------------
// 2. Points Table, Custom Tournament Points, NRR, All-Out Quota, Tie & No Result
// ---------------------------------------------------------------------------
// Pure NRR helper checks
assertSame(1.5, PointsAndNrrCalculator::calculateNrr(150, 120, 120, 120, 6), 'NRR: 150/20 - 120/20 = +1.500');
assertSame(-1.5, PointsAndNrrCalculator::calculateNrr(120, 120, 150, 120, 6), 'NRR: 120/20 - 150/20 = -1.500');
assertSame(0.0, PointsAndNrrCalculator::calculateNrr(0, 0, 0, 0, 6), 'NRR handles zero balls cleanly');

// All-out full quota rule ON vs OFF
assertSame(120, PointsAndNrrCalculator::resolveNrrBalls(90, 120, 10, 10, true), 'All-out uses full quota (120 balls) when enabled');
assertSame(90, PointsAndNrrCalculator::resolveNrrBalls(90, 120, 10, 10, false), 'All-out uses actual balls (90) when disabled');
assertSame(90, PointsAndNrrCalculator::resolveNrrBalls(90, 120, 7, 10, true), 'Not-all-out innings uses actual balls (90)');

// Tournament with CUSTOM points (Win=3, Tie=1.5, NR=1, Loss=0.5) & All-Out full quota ON
$customConfig = [
    'points_win'             => 3.0,
    'points_tie'             => 1.5,
    'points_no_result'       => 1.0,
    'points_loss'            => 0.5,
    'balls_per_over'         => 6,
    'nrr_all_out_full_quota' => 1,
];
$regTeams = [
    ['team_id' => 1, 'team_name' => 'Alpha', 'short_name' => 'ALP', 'group_id' => 10, 'group_name' => 'Group A'],
    ['team_id' => 2, 'team_name' => 'Beta',  'short_name' => 'BET', 'group_id' => 10, 'group_name' => 'Group A'],
    ['team_id' => 3, 'team_name' => 'Gamma', 'short_name' => 'GAM', 'group_id' => 10, 'group_name' => 'Group A'],
];
$matches = [
    // M1: Alpha beats Beta (Beta all out in 15.0 ov for 120 chasing 151 => counts as 20.0 ov for NRR!)
    [
        'team_a_id' => 1, 'team_b_id' => 2, 'group_id' => 10, 'status' => 'completed', 'winner_team_id' => 1,
        'regular_innings' => [
            ['batting_team_id' => 1, 'bowling_team_id' => 2, 'total_runs' => 150, 'legal_balls' => 120, 'wickets_lost' => 5, 'max_legal_balls' => 120, 'wickets_cap' => 10],
            ['batting_team_id' => 2, 'bowling_team_id' => 1, 'total_runs' => 120, 'legal_balls' => 90,  'wickets_lost' => 10,'max_legal_balls' => 120, 'wickets_cap' => 10],
        ],
    ],
    // M2: Beta ties Gamma (100 in 20 ov each)
    [
        'team_a_id' => 2, 'team_b_id' => 3, 'group_id' => 10, 'status' => 'tied', 'winner_team_id' => null,
        'regular_innings' => [
            ['batting_team_id' => 2, 'bowling_team_id' => 3, 'total_runs' => 100, 'legal_balls' => 120, 'wickets_lost' => 6, 'max_legal_balls' => 120, 'wickets_cap' => 10],
            ['batting_team_id' => 3, 'bowling_team_id' => 2, 'total_runs' => 100, 'legal_balls' => 120, 'wickets_lost' => 8, 'max_legal_balls' => 120, 'wickets_cap' => 10],
        ],
    ],
    // M3: Alpha vs Gamma No Result (rain) — points_no_result awarded, NRR untouched!
    [
        'team_a_id' => 1, 'team_b_id' => 3, 'group_id' => 10, 'status' => 'no_result', 'winner_team_id' => null,
        'regular_innings' => [
            ['batting_team_id' => 1, 'bowling_team_id' => 3, 'total_runs' => 60, 'legal_balls' => 30, 'wickets_lost' => 1, 'max_legal_balls' => 120, 'wickets_cap' => 10],
        ],
    ],
];

$standings = PointsAndNrrCalculator::calculateStandings($customConfig, $regTeams, $matches, ['10' => 2]);
assertSame('Alpha', $standings[0]['team_name'], 'Alpha ranks #1 with 4.0 pts (3 win + 1 NR)');
assertSame(4.0, $standings[0]['points'], 'Custom points: Alpha = 3.0 + 1.0 = 4.0');
assertSame(true, $standings[0]['is_qualified'], 'Top 2 qualification flag set for #1 Alpha');
assertSame(120, $standings[0]['legal_balls_faced'], 'No Result match excluded from Alpha balls faced');
assertSame(1.5, $standings[0]['nrr'], 'Alpha NRR = 150/20 - 120/20 = +1.500 (Beta all-out counted as full 20 ov)');

assertSame('Gamma', $standings[1]['team_name'], 'Gamma ranks #2 (2.5 pts = 1.5 tie + 1.0 NR)');
assertSame(2.5, $standings[1]['points'], 'Custom points: Gamma = 1.5 + 1.0 = 2.5');
assertSame(true, $standings[1]['is_qualified'], 'Top 2 qualification flag set for #2 Gamma');

assertSame('Beta', $standings[2]['team_name'], 'Beta ranks #3 (2.0 pts = 0.5 loss + 1.5 tie)');
assertSame(2.0, $standings[2]['points'], 'Custom points: Beta = 0.5 + 1.5 = 2.0');
assertSame(false, $standings[2]['is_qualified'], '#3 Beta is NOT qualified for top-2');
assertSame(240, $standings[2]['legal_balls_faced'], 'Beta all-out counted as 120 + 120 = 240 legal balls');

// Determinism check: running standings twice yields byte-identical output
$standings2 = PointsAndNrrCalculator::calculateStandings($customConfig, $regTeams, $matches, ['10' => 2]);
assertSame($standings, $standings2, 'Standings recalculation is 100% deterministic');

// ---------------------------------------------------------------------------
// 3. Leaderboards (all 10) & Award Suggestions
// ---------------------------------------------------------------------------
$statRows = [
    ['match_id' => 1, 'player_id' => 1, 'player_uuid' => 'p1', 'player_name' => 'Asha Batter', 'team_name' => 'Alpha', 'team_short' => 'ALP', 'batting_position' => 1, 'runs_scored' => 82, 'balls_faced' => 41, 'fours_hit' => 8, 'sixes_hit' => 4, 'is_out' => 0, 'legal_balls_bowled' => 0, 'maidens_bowled' => 0, 'runs_conceded' => 0, 'wickets_credited' => 0, 'catches_taken' => 2, 'stumpings_made' => 0, 'run_outs_direct' => 0, 'run_outs_assisted' => 0],
    ['match_id' => 1, 'player_id' => 2, 'player_uuid' => 'p2', 'player_name' => 'Ravi Bowler', 'team_name' => 'Beta', 'team_short' => 'BET', 'batting_position' => 8, 'runs_scored' => 18, 'balls_faced' => 12, 'fours_hit' => 2, 'sixes_hit' => 1, 'is_out' => 1, 'legal_balls_bowled' => 24, 'maidens_bowled' => 1, 'runs_conceded' => 16, 'wickets_credited' => 4, 'catches_taken' => 1, 'stumpings_made' => 0, 'run_outs_direct' => 0, 'run_outs_assisted' => 0],
    ['match_id' => 1, 'player_id' => 3, 'player_uuid' => 'p3', 'player_name' => 'Neha Econ', 'team_name' => 'Gamma', 'team_short' => 'GAM', 'batting_position' => null, 'runs_scored' => 0, 'balls_faced' => 0, 'fours_hit' => 0, 'sixes_hit' => 0, 'is_out' => 0, 'legal_balls_bowled' => 24, 'maidens_bowled' => 2, 'runs_conceded' => 12, 'wickets_credited' => 2, 'catches_taken' => 0, 'stumpings_made' => 0, 'run_outs_direct' => 1, 'run_outs_assisted' => 0],
];

$agg = LeaderboardCalculator::aggregatePlayers($statRows, 6);
$boards = LeaderboardCalculator::buildLeaderboards($agg, 5, 1, 10, 6);

assertSame(10, count($boards), 'Produces all 10 required leaderboards');
assertSame('Asha Batter', $boards['most_runs'][0]['player_name'], 'Most Runs leader = Asha');
assertSame('Ravi Bowler', $boards['most_wickets'][0]['player_name'], 'Most Wickets leader = Ravi');
assertSame('82*', $boards['highest_score'][0]['highest_score_text'], 'Highest Score preserves not-out asterisk');
assertSame('Asha Batter', $boards['best_average'][0]['player_name'], 'Best Average leader = Asha');
assertSame(200.0, $boards['best_strike_rate'][0]['strike_rate'], 'Best Strike Rate = 200.00 (82/41)');
assertSame('4/16', $boards['best_bowling_figures'][0]['best_figures_text'], 'Best Bowling Figures = 4/16');
assertSame('Neha Econ', $boards['best_economy'][0]['player_name'], 'Best Economy leader = Neha (3.00)');
assertSame(8, $boards['most_fours'][0]['fours_hit'], 'Most Fours = 8');
assertSame(4, $boards['most_sixes'][0]['sixes_hit'], 'Most Sixes = 4');
assertSame('Asha Batter', $boards['most_catches'][0]['player_name'], 'Most Catches leader = Asha');

$suggestions = LeaderboardCalculator::suggestAwards($agg);
assertSame(4, count($suggestions), 'Generates 4 auto-suggested tournament awards from verified stats');
