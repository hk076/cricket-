<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\WicketValidator;

/**
 * Pure Over-by-Over Summary Calculator.
 * Groups non-reversed `ball_events` + `ball_dismissals` by over index
 * with ball badges, bowler(s), runs, wickets, extras, and cumulative score.
 */
final class OverSummaryCalculator
{
    /**
     * @param array<int, array<string, mixed>> $events Ordered ASC by event_seq
     * @param array<int, array<int, array<string, mixed>>> $dismissalsByEventId
     * @param array<int, string> $playerNames Map player_id => full_name
     * @return array<int, array<string, mixed>>
     */
    public static function calculate(
        array $events,
        array $dismissalsByEventId = [],
        array $playerNames = []
    ): array {
        $overs = [];
        $cumRuns = 0;
        $cumWickets = 0;

        foreach ($events as $ev) {
            if (!empty($ev['is_reversed'])) {
                continue;
            }

            $overIdx = (int) ($ev['over_number'] ?? 0);
            if (!isset($overs[$overIdx])) {
                $overs[$overIdx] = [
                    'over_number'       => $overIdx + 1,
                    'over_index'        => $overIdx,
                    'bowler_ids'        => [],
                    'bowler_names'      => [],
                    'runs'              => 0,
                    'wickets'           => 0,
                    'extras'            => 0,
                    'legal_balls'       => 0,
                    'fours'             => 0,
                    'sixes'             => 0,
                    'balls'             => [],
                    'cumulative_runs'   => 0,
                    'cumulative_wickets'=> 0,
                ];
            }

            $bwId = (int) ($ev['bowler_player_id'] ?? 0);
            if ($bwId > 0 && !in_array($bwId, $overs[$overIdx]['bowler_ids'], true)) {
                $overs[$overIdx]['bowler_ids'][] = $bwId;
                $overs[$overIdx]['bowler_names'][] = $playerNames[$bwId] ?? ('Player #' . $bwId);
            }

            $extraType = (string) ($ev['extra_type'] ?? 'none');
            $rb = (int) ($ev['runs_batter'] ?? 0);
            $re = (int) ($ev['runs_extra'] ?? 0);
            $rp = (int) ($ev['runs_penalty'] ?? 0);
            $evTotal = (int) ($ev['total_runs'] ?? ($rb + $re + $rp));
            $isLegal = (int) ($ev['is_legal_delivery'] ?? 1);
            $isFour = (int) ($ev['is_boundary_four'] ?? 0);
            $isSix = (int) ($ev['is_boundary_six'] ?? 0);

            $evId = (int) ($ev['id'] ?? 0);
            $evDismissals = $dismissalsByEventId[$evId] ?? ($ev['dismissals'] ?? []);
            $wicketsThisBall = 0;
            $hasDismissalBadge = false;
            foreach ($evDismissals as $d) {
                $hasDismissalBadge = true;
                if (WicketValidator::countsAsTeamWicket((string) ($d['dismissal_type'] ?? ''))) {
                    $wicketsThisBall += 1;
                }
            }

            $cumRuns += $evTotal;
            $cumWickets += $wicketsThisBall;

            $overs[$overIdx]['runs'] += $evTotal;
            $overs[$overIdx]['wickets'] += $wicketsThisBall;
            $overs[$overIdx]['extras'] += $re + $rp;
            $overs[$overIdx]['legal_balls'] += $isLegal;
            $overs[$overIdx]['fours'] += $isFour;
            $overs[$overIdx]['sixes'] += $isSix;
            $overs[$overIdx]['cumulative_runs'] = $cumRuns;
            $overs[$overIdx]['cumulative_wickets'] = $cumWickets;
            $overs[$overIdx]['balls'][] = [
                'event_seq'   => (int) ($ev['event_seq'] ?? 0),
                'label'       => ScorecardRebuilder::formatBallBadge($extraType, $rb, $re, $rp, $hasDismissalBadge),
                'is_wicket'   => $wicketsThisBall > 0,
                'is_boundary' => ($isFour === 1 || $isSix === 1),
                'extra_type'  => $extraType,
                'total_runs'  => $evTotal,
            ];
        }

        ksort($overs, SORT_NUMERIC);
        return array_values($overs);
    }
}
