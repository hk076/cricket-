<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Scoring\WicketValidator;

/**
 * Pure Batting Partnership Calculator.
 * Derives every wicket and unbroken partnership strictly from chronological
 * non-reversed `ball_events` + `ball_dismissals`.
 */
final class PartnershipCalculator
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
        int $ballsPerOver = 6,
        array $playerNames = []
    ): array {
        $bpo = max(1, $ballsPerOver);
        $partnerships = [];
        $active = null;
        $wicketNumber = 0;
        $legalBallsTotal = 0;

        $startPartnership = static function (int $p1, int $p2, string $startOvers) use (&$active, &$wicketNumber): void {
            $a = min($p1, $p2);
            $b = max($p1, $p2);
            $active = [
                'wicket_number' => $wicketNumber + 1,
                'player_a_id'   => $a,
                'player_b_id'   => $b,
                'runs_a'        => 0,
                'balls_a'       => 0,
                'runs_b'        => 0,
                'balls_b'       => 0,
                'extras'        => 0,
                'total_runs'    => 0,
                'total_balls'   => 0,
                'fours'         => 0,
                'sixes'         => 0,
                'start_overs'   => $startOvers,
                'end_overs'     => $startOvers,
                'is_unbroken'   => true,
                'dismissed_id'  => null,
            ];
        };

        $finalize = static function (bool $unbroken, ?int $dismissedId, string $endOvers) use (&$active, &$partnerships, $playerNames): void {
            if ($active === null) {
                return;
            }
            $active['is_unbroken'] = $unbroken;
            $active['dismissed_id'] = $dismissedId;
            $active['end_overs'] = $endOvers;
            $active['player_a_name'] = $playerNames[$active['player_a_id']] ?? ('Player #' . $active['player_a_id']);
            $active['player_b_name'] = $playerNames[$active['player_b_id']] ?? ('Player #' . $active['player_b_id']);
            $partnerships[] = $active;
            $active = null;
        };

        foreach ($events as $ev) {
            if (!empty($ev['is_reversed'])) {
                continue;
            }

            $sId = (int) ($ev['striker_player_id'] ?? 0);
            $nsId = (int) ($ev['non_striker_player_id'] ?? 0);
            if ($sId <= 0 || $nsId <= 0 || $sId === $nsId) {
                continue;
            }

            $currentOvers = StrikeAndOverCalculator::formatOvers($legalBallsTotal, $bpo);
            $pairA = min($sId, $nsId);
            $pairB = max($sId, $nsId);

            // Start new partnership if none active or batter pair changed (e.g. after wicket/retired hurt)
            if ($active === null || $active['player_a_id'] !== $pairA || $active['player_b_id'] !== $pairB) {
                if ($active !== null) {
                    $finalize(true, null, $currentOvers);
                }
                $startPartnership($sId, $nsId, $currentOvers);
            }

            $extraType = (string) ($ev['extra_type'] ?? 'none');
            $runsBatter = (int) ($ev['runs_batter'] ?? 0);
            $runsExtra = (int) ($ev['runs_extra'] ?? 0);
            $runsPenalty = (int) ($ev['runs_penalty'] ?? 0);
            $evTotal = (int) ($ev['total_runs'] ?? ($runsBatter + $runsExtra + $runsPenalty));
            $isLegal = (int) ($ev['is_legal_delivery'] ?? 1);
            $countsBall = !in_array($extraType, ['wide', 'penalty'], true);

            $active['total_runs'] += $evTotal;
            $active['extras'] += $runsExtra + $runsPenalty;
            $active['fours'] += (int) ($ev['is_boundary_four'] ?? 0);
            $active['sixes'] += (int) ($ev['is_boundary_six'] ?? 0);

            if ($sId === $active['player_a_id']) {
                $active['runs_a'] += $runsBatter;
                if ($countsBall) {
                    $active['balls_a'] += 1;
                }
            } else {
                $active['runs_b'] += $runsBatter;
                if ($countsBall) {
                    $active['balls_b'] += 1;
                }
            }

            if ($countsBall) {
                $active['total_balls'] += 1;
            }

            if ($isLegal === 1) {
                $legalBallsTotal += 1;
            }

            $afterOvers = StrikeAndOverCalculator::formatOvers($legalBallsTotal, $bpo);
            $active['end_overs'] = $afterOvers;

            $evId = (int) ($ev['id'] ?? 0);
            $evDismissals = $dismissalsByEventId[$evId] ?? ($ev['dismissals'] ?? []);
            foreach ($evDismissals as $d) {
                $dType = (string) ($d['dismissal_type'] ?? '');
                $dPid = (int) ($d['dismissed_player_id'] ?? 0);
                if (WicketValidator::countsAsTeamWicket($dType)) {
                    $wicketNumber += 1;
                    $finalize(false, $dPid > 0 ? $dPid : null, $afterOvers);
                } else {
                    // Retired hurt pauses/closes the active stand without incrementing wicket count
                    $finalize(true, null, $afterOvers);
                }
            }
        }

        if ($active !== null) {
            $finalize(true, null, StrikeAndOverCalculator::formatOvers($legalBallsTotal, $bpo));
        }

        return $partnerships;
    }
}
