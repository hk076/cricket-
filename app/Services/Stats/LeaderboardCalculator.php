<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Services\Scoring\StrikeAndOverCalculator;

/**
 * Pure Tournament Player Aggregation, Leaderboard & Award Suggestion Calculator.
 * Produces all 10 required cricket leaderboards strictly from verified match stat rows.
 */
final class LeaderboardCalculator
{
    /**
     * Aggregate per-innings player_match_statistics rows into career/tournament player totals.
     *
     * @param array<int, array<string, mixed>> $statRows
     * @return array<int, array<string, mixed>>
     */
    public static function aggregatePlayers(array $statRows, int $ballsPerOver = 6): array
    {
        $bpo = max(1, $ballsPerOver);
        $players = [];

        foreach ($statRows as $r) {
            $pid = (int) ($r['player_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            if (!isset($players[$pid])) {
                $players[$pid] = [
                    'player_id'           => $pid,
                    'player_uuid'         => (string) ($r['player_uuid'] ?? ''),
                    'player_name'         => (string) ($r['player_name'] ?? ('Player #' . $pid)),
                    'team_name'           => (string) ($r['team_name'] ?? ''),
                    'team_short'          => (string) ($r['team_short'] ?? ''),
                    'matches_set'         => [],
                    'batting_innings'     => 0,
                    'not_outs'            => 0,
                    'dismissals'          => 0,
                    'runs_scored'         => 0,
                    'balls_faced'         => 0,
                    'fours_hit'           => 0,
                    'sixes_hit'           => 0,
                    'fifties'             => 0,
                    'hundreds'            => 0,
                    'highest_score'       => 0,
                    'highest_not_out'     => false,
                    'highest_balls'       => 0,
                    'batting_average'     => 0.0,
                    'strike_rate'         => 0.0,
                    'bowling_innings'     => 0,
                    'legal_balls_bowled'  => 0,
                    'overs_bowled_text'   => '0.0',
                    'maidens_bowled'      => 0,
                    'runs_conceded'       => 0,
                    'wickets_credited'    => 0,
                    'wides_bowled'        => 0,
                    'no_balls_bowled'     => 0,
                    'best_wickets'        => 0,
                    'best_runs'           => 0,
                    'best_figures_text'   => '—',
                    'bowling_average'     => 0.0,
                    'economy'             => 0.0,
                    'catches_taken'       => 0,
                    'stumpings_made'      => 0,
                    'run_outs_direct'     => 0,
                    'run_outs_assisted'   => 0,
                    'mvp_points'          => 0.0,
                ];
            }

            $p = &$players[$pid];
            $matchId = (int) ($r['match_id'] ?? 0);
            if ($matchId > 0) {
                $p['matches_set'][$matchId] = true;
            }

            // Batting
            $batted = ($r['batting_position'] !== null) || ((int) ($r['balls_faced'] ?? 0) > 0) || ((int) ($r['runs_scored'] ?? 0) > 0) || !empty($r['is_out']);
            if ($batted) {
                $runs = (int) ($r['runs_scored'] ?? 0);
                $balls = (int) ($r['balls_faced'] ?? 0);
                $isOut = !empty($r['is_out']);

                $p['batting_innings'] += 1;
                if ($isOut) {
                    $p['dismissals'] += 1;
                } else {
                    $p['not_outs'] += 1;
                }
                $p['runs_scored'] += $runs;
                $p['balls_faced'] += $balls;
                $p['fours_hit'] += (int) ($r['fours_hit'] ?? 0);
                $p['sixes_hit'] += (int) ($r['sixes_hit'] ?? 0);

                if ($runs >= 100) {
                    $p['hundreds'] += 1;
                } elseif ($runs >= 50) {
                    $p['fifties'] += 1;
                }

                if ($runs > $p['highest_score'] || ($runs === $p['highest_score'] && !$isOut && $p['highest_not_out'])) {
                    $p['highest_score'] = $runs;
                    $p['highest_not_out'] = !$isOut;
                    $p['highest_balls'] = $balls;
                }
            }

            // Bowling
            $lbb = (int) ($r['legal_balls_bowled'] ?? 0);
            $bwRuns = (int) ($r['runs_conceded'] ?? 0);
            $bwWkts = (int) ($r['wickets_credited'] ?? 0);
            if ($lbb > 0 || $bwRuns > 0 || $bwWkts > 0 || (int) ($r['wides_bowled'] ?? 0) > 0 || (int) ($r['no_balls_bowled'] ?? 0) > 0) {
                $p['bowling_innings'] += 1;
                $p['legal_balls_bowled'] += $lbb;
                $p['maidens_bowled'] += (int) ($r['maidens_bowled'] ?? 0);
                $p['runs_conceded'] += $bwRuns;
                $p['wickets_credited'] += $bwWkts;
                $p['wides_bowled'] += (int) ($r['wides_bowled'] ?? 0);
                $p['no_balls_bowled'] += (int) ($r['no_balls_bowled'] ?? 0);

                if ($bwWkts > $p['best_wickets'] || ($bwWkts === $p['best_wickets'] && ($p['best_figures_text'] === '—' || $bwRuns < $p['best_runs']))) {
                    $p['best_wickets'] = $bwWkts;
                    $p['best_runs'] = $bwRuns;
                    $p['best_figures_text'] = $bwWkts . '/' . $bwRuns;
                }
            }

            // Fielding
            $p['catches_taken'] += (int) ($r['catches_taken'] ?? 0);
            $p['stumpings_made'] += (int) ($r['stumpings_made'] ?? 0);
            $p['run_outs_direct'] += (int) ($r['run_outs_direct'] ?? 0);
            $p['run_outs_assisted'] += (int) ($r['run_outs_assisted'] ?? 0);
            unset($p);
        }

        $result = [];
        foreach ($players as $p) {
            $p['matches_played'] = count($p['matches_set']);
            unset($p['matches_set']);

            $p['batting_average'] = $p['dismissals'] > 0
                ? round($p['runs_scored'] / $p['dismissals'], 2)
                : (float) $p['runs_scored'];
            $p['strike_rate'] = $p['balls_faced'] > 0
                ? round(($p['runs_scored'] / $p['balls_faced']) * 100, 2)
                : 0.0;
            $p['overs_bowled_text'] = StrikeAndOverCalculator::formatOvers($p['legal_balls_bowled'], $bpo);
            $p['economy'] = StrikeAndOverCalculator::calculateRunRate($p['runs_conceded'], $p['legal_balls_bowled'], $bpo);
            $p['bowling_average'] = $p['wickets_credited'] > 0
                ? round($p['runs_conceded'] / $p['wickets_credited'], 2)
                : 0.0;
            $p['highest_score_text'] = $p['highest_score'] . ($p['highest_not_out'] ? '*' : '');

            // Balanced tournament MVP index
            $p['mvp_points'] = round(
                ($p['runs_scored'] * 1.0)
                + ($p['fours_hit'] * 0.5)
                + ($p['sixes_hit'] * 1.0)
                + ($p['wickets_credited'] * 20.0)
                + ($p['maidens_bowled'] * 5.0)
                + ($p['catches_taken'] * 8.0)
                + ($p['stumpings_made'] * 10.0)
                + ($p['run_outs_direct'] * 10.0)
                + ($p['run_outs_assisted'] * 5.0),
                1
            );
            $result[] = $p;
        }

        return $result;
    }

    /**
     * Build all 10 required tournament leaderboards.
     *
     * @param array<int, array<string, mixed>> $aggregatedPlayers
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function buildLeaderboards(
        array $aggregatedPlayers,
        int $limit = 10,
        int $minBatInnings = 1,
        int $minBallsFaced = 1,
        int $minBallsBowled = 6
    ): array {
        $top = static function (array $list, callable $filter, callable $sort) use ($limit): array {
            $filtered = array_values(array_filter($list, $filter));
            usort($filtered, $sort);
            return array_slice($filtered, 0, max(1, $limit));
        };

        return [
            'most_runs' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['runs_scored'] > 0,
                static fn (array $a, array $b): int => ($b['runs_scored'] <=> $a['runs_scored']) ?: ($a['balls_faced'] <=> $b['balls_faced'])
            ),
            'most_wickets' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['wickets_credited'] > 0,
                static fn (array $a, array $b): int => ($b['wickets_credited'] <=> $a['wickets_credited']) ?: ($a['economy'] <=> $b['economy'])
            ),
            'highest_score' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['batting_innings'] > 0,
                static fn (array $a, array $b): int => ($b['highest_score'] <=> $a['highest_score']) ?: ((int) $b['highest_not_out'] <=> (int) $a['highest_not_out'])
            ),
            'best_average' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['batting_innings'] >= $minBatInnings && $p['runs_scored'] > 0,
                static fn (array $a, array $b): int => ($b['batting_average'] <=> $a['batting_average']) ?: ($b['runs_scored'] <=> $a['runs_scored'])
            ),
            'best_strike_rate' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['balls_faced'] >= $minBallsFaced && $p['runs_scored'] > 0,
                static fn (array $a, array $b): int => ($b['strike_rate'] <=> $a['strike_rate']) ?: ($b['runs_scored'] <=> $a['runs_scored'])
            ),
            'best_bowling_figures' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['best_figures_text'] !== '—',
                static fn (array $a, array $b): int => ($b['best_wickets'] <=> $a['best_wickets']) ?: ($a['best_runs'] <=> $b['best_runs'])
            ),
            'best_economy' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['legal_balls_bowled'] >= $minBallsBowled,
                static fn (array $a, array $b): int => ($a['economy'] <=> $b['economy']) ?: ($b['legal_balls_bowled'] <=> $a['legal_balls_bowled'])
            ),
            'most_fours' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['fours_hit'] > 0,
                static fn (array $a, array $b): int => ($b['fours_hit'] <=> $a['fours_hit']) ?: ($b['runs_scored'] <=> $a['runs_scored'])
            ),
            'most_sixes' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['sixes_hit'] > 0,
                static fn (array $a, array $b): int => ($b['sixes_hit'] <=> $a['sixes_hit']) ?: ($b['runs_scored'] <=> $a['runs_scored'])
            ),
            'most_catches' => $top(
                $aggregatedPlayers,
                static fn (array $p): bool => $p['catches_taken'] > 0,
                static fn (array $a, array $b): int => ($b['catches_taken'] <=> $a['catches_taken']) ?: ($b['stumpings_made'] <=> $a['stumpings_made'])
            ),
        ];
    }

    /**
     * Suggest top tournament award recipients strictly from verified aggregated player stats.
     *
     * @param array<int, array<string, mixed>> $aggregatedPlayers
     * @return array<int, array<string, mixed>>
     */
    public static function suggestAwards(array $aggregatedPlayers): array
    {
        if ($aggregatedPlayers === []) {
            return [];
        }
        $suggestions = [];

        $mvpList = $aggregatedPlayers;
        usort($mvpList, static fn (array $a, array $b): int => $b['mvp_points'] <=> $a['mvp_points']);
        if (($mvpList[0]['mvp_points'] ?? 0) > 0) {
            $suggestions[] = [
                'award_type'   => 'player_of_tournament',
                'award_title'  => 'Player of the Tournament (MVP)',
                'player_id'    => $mvpList[0]['player_id'],
                'player_uuid'  => $mvpList[0]['player_uuid'],
                'player_name'  => $mvpList[0]['player_name'],
                'team_name'    => $mvpList[0]['team_name'],
                'metric_value' => $mvpList[0]['mvp_points'] . ' MVP pts',
            ];
        }

        $boards = self::buildLeaderboards($aggregatedPlayers, 1, 1, 1, 1);
        if (!empty($boards['most_runs'][0])) {
            $b = $boards['most_runs'][0];
            $suggestions[] = [
                'award_type'   => 'orange_cap',
                'award_title'  => 'Best Batter (Most Runs)',
                'player_id'    => $b['player_id'],
                'player_uuid'  => $b['player_uuid'],
                'player_name'  => $b['player_name'],
                'team_name'    => $b['team_name'],
                'metric_value' => $b['runs_scored'] . ' runs (' . $b['batting_innings'] . ' inns)',
            ];
        }
        if (!empty($boards['most_wickets'][0])) {
            $w = $boards['most_wickets'][0];
            $suggestions[] = [
                'award_type'   => 'purple_cap',
                'award_title'  => 'Best Bowler (Most Wickets)',
                'player_id'    => $w['player_id'],
                'player_uuid'  => $w['player_uuid'],
                'player_name'  => $w['player_name'],
                'team_name'    => $w['team_name'],
                'metric_value' => $w['wickets_credited'] . ' wkts (Eco ' . number_format((float) $w['economy'], 2) . ')',
            ];
        }
        if (!empty($boards['most_catches'][0])) {
            $f = $boards['most_catches'][0];
            $suggestions[] = [
                'award_type'   => 'best_fielder',
                'award_title'  => 'Best Fielder (Most Catches)',
                'player_id'    => $f['player_id'],
                'player_uuid'  => $f['player_uuid'],
                'player_name'  => $f['player_name'],
                'team_name'    => $f['team_name'],
                'metric_value' => $f['catches_taken'] . ' catches',
            ];
        }

        return $suggestions;
    }
}
