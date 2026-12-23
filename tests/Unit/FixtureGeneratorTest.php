<?php

declare(strict_types=1);

use App\Services\FixtureGenerator;
use App\Services\MatchService;

// 1. League Single Round-Robin (Even: 4 teams => 6 matches, 3 rounds, 0 BYEs)
$fourTeams = [
    ['team_id' => 1, 'team_name' => 'Alpha XI', 'short_name' => 'ALP'],
    ['team_id' => 2, 'team_name' => 'Beta CC', 'short_name' => 'BET'],
    ['team_id' => 3, 'team_name' => 'Gamma Royals', 'short_name' => 'GAM'],
    ['team_id' => 4, 'team_name' => 'Delta Kings', 'short_name' => 'DEL'],
];
$league4 = FixtureGenerator::generateLeague($fourTeams, false, 10, 1, null);
assertSame(6, count($league4['matches']), '4-team single league produces 6 matches');
assertSame(3, $league4['rounds_total'], '4-team single league has 3 rounds');
assertSame(0, count($league4['byes']), '4-team league has zero BYEs');

// 2. League Single Round-Robin (Odd: 5 teams => 10 matches, 5 rounds, 5 BYEs — 1 per team)
$fiveTeams = array_merge($fourTeams, [
    ['team_id' => 5, 'team_name' => 'Epsilon Stars', 'short_name' => 'EPS'],
]);
$league5 = FixtureGenerator::generateLeague($fiveTeams, false, 10, 1, null);
assertSame(10, count($league5['matches']), '5-team single league produces 10 matches');
assertSame(5, $league5['rounds_total'], '5-team single league has 5 rounds');
assertSame(5, count($league5['byes']), '5-team single league produces 5 BYE slots');
$byeCounts = [];
foreach ($league5['byes'] as $b) {
    $byeCounts[$b['team_id']] = ($byeCounts[$b['team_id']] ?? 0) + 1;
}
assertSame(5, count($byeCounts), 'Every team in 5-team league receives exactly 1 BYE');

// 3. League Double Round-Robin (4 teams => 12 matches, 6 rounds)
$league4Double = FixtureGenerator::generateLeague($fourTeams, true, 10, 1, null);
assertSame(12, count($league4Double['matches']), '4-team double league produces 12 matches');
assertSame(6, $league4Double['rounds_total'], '4-team double league has 6 rounds');

// 4. Knockout (Power of 2: 8 teams => 4 R1 matches, 0 BYEs)
$eightTeams = [];
for ($i = 1; $i <= 8; $i++) {
    $eightTeams[] = ['team_id' => $i, 'team_name' => "Team {$i}", 'short_name' => "T{$i}", 'seed_number' => $i];
}
$ko8 = FixtureGenerator::generateKnockout($eightTeams, 20, 2, null);
assertSame(8, $ko8['bracket_size'], '8-team knockout bracket size is 8');
assertSame(4, count($ko8['matches']), '8-team knockout has 4 Round 1 matches');
assertSame(0, count($ko8['byes']), '8-team knockout has 0 BYEs');

// 5. Knockout (Non-power of 2: 6 teams => bracket 8, 2 BYEs for top seeds, 2 R1 matches)
$sixTeams = array_slice($eightTeams, 0, 6);
$ko6 = FixtureGenerator::generateKnockout($sixTeams, 20, 2, null);
assertSame(8, $ko6['bracket_size'], '6-team knockout bracket size is 8');
assertSame(2, count($ko6['byes']), '6-team knockout grants 2 Round 1 BYEs');
assertSame(1, $ko6['byes'][0]['team_id'], 'Top seed #1 receives first BYE');
assertSame(2, $ko6['byes'][1]['team_id'], 'Second seed #2 receives second BYE');
assertSame(2, count($ko6['matches']), '6-team knockout has 2 Round 1 matches');

// 6. Duplicate Prevention (regenerating preserves existing & skips all duplicates)
$dedupFull = FixtureGenerator::filterDuplicates($league5['matches'], $league5['matches'], false);
assertSame(0, count($dedupFull['to_create']), 'Regenerating identical league fixtures creates 0 duplicates');
assertSame(10, $dedupFull['skipped_duplicates'], 'All 10 existing matches are skipped');

$partialExisting = [
    ['team_a_id' => 2, 'team_b_id' => 1, 'fixture_key' => null, 'status' => 'completed'],
];
$dedupPartial = FixtureGenerator::filterDuplicates($league4['matches'], $partialExisting, false);
assertSame(5, count($dedupPartial['to_create']), 'Existing reversed completed pair (2 vs 1) is skipped safely');
assertSame(1, $dedupPartial['skipped_duplicates'], '1 duplicate skipped against completed manual match');

// 7. Schedule Assignment
$scheduled = FixtureGenerator::assignSchedule(array_slice($league4['matches'], 0, 3), '2026-05-10', '09:30', 2, 1, [101, 102]);
assertSame('2026-05-10 09:30:00', $scheduled[0]['scheduled_at_utc'], 'First match scheduled at start slot');
assertSame('2026-05-10 13:30:00', $scheduled[1]['scheduled_at_utc'], 'Second match scheduled +4 hours same day');
assertSame('2026-05-11 09:30:00', $scheduled[2]['scheduled_at_utc'], 'Third match rolls to next day');
assertSame(101, $scheduled[0]['venue_id'], 'Venue rotates index 0');
assertSame(102, $scheduled[1]['venue_id'], 'Venue rotates index 1');

// 8. Match Status Allow-list (all 7 required statuses)
foreach (['scheduled', 'toss', 'live', 'innings_break', 'completed', 'abandoned', 'postponed'] as $st) {
    assertTrue(MatchService::isValidStatus($st), "Match status '{$st}' is accepted");
}
assertTrue(!MatchService::isValidStatus('deleted'), 'Invalid match status is rejected');

// 9. Toss & Batting-First Resolution
assertSame(10, MatchService::resolveBattingFirstTeamId(10, 20, 10, 'bat'), 'Winner chooses bat => winner bats first');
assertSame(20, MatchService::resolveBattingFirstTeamId(10, 20, 10, 'bowl'), 'Winner chooses bowl => opponent bats first');
assertSame(null, MatchService::resolveBattingFirstTeamId(10, 20, 99, 'bat'), 'Non-participating team rejected for toss winner');

// 10. UTC DateTime parsing
assertSame('2026-06-15 14:30:00', MatchService::parseDateTimeToUtc('2026-06-15T14:30', new DateTimeZone('UTC')), 'datetime-local parses to UTC SQL format');
assertSame('2026-06-15 09:00:00', MatchService::parseDateTimeToUtc('2026-06-15T14:30', new DateTimeZone('Asia/Kolkata')), 'IST 14:30 input stored as 09:00 UTC');
assertSame('2026-06-15T14:30', utc_to_input('2026-06-15 09:00:00'), 'UTC prefill converts back to IST for datetime-local');
assertSame('15 Jun 2026, 02:30 PM IST', utc_to_local('2026-06-15 09:00:00'), 'UTC displays as IST');
$istSched = FixtureGenerator::assignSchedule(array_slice($league4['matches'], 0, 1), '2026-05-10', '09:30', 2, 1, [], new DateTimeZone('Asia/Kolkata'));
assertSame('2026-05-10 04:00:00', $istSched[0]['scheduled_at_utc'], 'Fixture slot 09:30 IST stored as 04:00 UTC');
assertSame(null, MatchService::parseDateTimeToUtc('2026-02-30 10:00'), 'Impossible date rejected');
assertSame(null, MatchService::parseDateTimeToUtc('not-a-date'), 'Invalid datetime returns null');
