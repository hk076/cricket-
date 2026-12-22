<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Rain / DLS-Inspired Revised Target Calculator v2 (Pure PHP — T20 & Limited Overs).
 * Supports single & multiple rain interruptions in both Team 1 and Team 2 innings.
 */
final class DlsCalculator
{
    /**
     * Calculate remaining resource percentage (0–100) from overs left and wickets lost.
     */
    public static function resourcePercent(float $oversRemaining, int $wicketsLost, int $maxOvers = 20): float
    {
        $max = max(1, min(50, $maxOvers));
        $ov = max(0.0, min((float) $max, $oversRemaining));
        $w = max(0, min(10, $wicketsLost));
        if ($ov <= 0.0 || $w >= 10) {
            return 0.0;
        }

        $wicketFactor = pow(max(0.0, (10 - $w) / 10), 0.72);
        $b = 0.035 * (50.0 / $max);
        $maxRes = 1.0 - exp(-$b * $max);
        $curRes = (1.0 - exp(-$b * $ov)) * $wicketFactor;
        return round(max(0.0, min(100.0, ($curRes / max(0.0001, $maxRes)) * 100.0)), 2);
    }

    /**
     * Backwards-compatible single-interruption Team 2 revised target calculator.
     *
     * @return array{team1_score: int, r1: float, r2: float, par_score: int, revised_target: int, summary: string}
     */
    public static function calculateRevisedTarget(
        int $team1Score,
        int $maxOvers,
        int $team2RevisedOvers,
        int $wicketsLostAtStop = 0,
        float $oversBowledBeforeStop = 0.0
    ): array {
        $t2Stops = [];
        $oversLost = max(0.0, (float) $maxOvers - (float) $team2RevisedOvers);
        if ($oversLost > 0.0) {
            $t2Stops[] = [
                'overs_bowled' => $oversBowledBeforeStop,
                'wickets_lost' => $wicketsLostAtStop,
                'overs_lost'   => $oversLost,
            ];
        }
        $res = self::calculateMultiStopTarget($team1Score, $maxOvers, [], $t2Stops);
        return [
            'team1_score'    => $res['team1_score'],
            'r1'             => $res['r1'],
            'r2'             => $res['r2'],
            'par_score'      => $res['par_score'],
            'revised_target' => $res['revised_target'],
            'summary'        => $res['summary'],
        ];
    }

    /**
     * DLS v2: Supports Team 1 rain stops AND multiple rain interruptions in Team 2!
     *
     * @param array<int, array{overs_bowled: float, wickets_lost: int, overs_lost: float}> $team1Stops
     * @param array<int, array{overs_bowled: float, wickets_lost: int, overs_lost: float}> $team2Stops
     * @return array{team1_score: int, r1: float, r2: float, t2_overs_available: int, par_score: int, revised_target: int, summary: string}
     */
    public static function calculateMultiStopTarget(
        int $team1Score,
        int $maxOvers,
        array $team1Stops = [],
        array $team2Stops = []
    ): array {
        $score = max(0, $team1Score);
        $max = max(1, min(50, $maxOvers));
        $baseR = self::resourcePercent((float) $max, 0, $max);

        // Compute Team 1 effective resource R1 after any Team 1 interruptions
        $r1 = $baseR;
        $t1LeftMax = (float) $max;
        foreach ($team1Stops as $stop) {
            $bowled = max(0.0, (float) ($stop['overs_bowled'] ?? 0));
            $lost = max(0.0, min($t1LeftMax - $bowled, (float) ($stop['overs_lost'] ?? 0)));
            $wkts = max(0, min(9, (int) ($stop['wickets_lost'] ?? 0)));
            if ($lost <= 0.0) {
                continue;
            }
            $rBefore = self::resourcePercent($t1LeftMax - $bowled, $wkts, $max);
            $rAfter = self::resourcePercent($t1LeftMax - $bowled - $lost, $wkts, $max);
            $r1 = max(0.0, $r1 - ($rBefore - $rAfter));
            $t1LeftMax = max(1.0, $t1LeftMax - $lost);
        }
        $r1 = round($r1, 2);

        // Compute Team 2 effective resource R2 after 1 or multiple Team 2 interruptions
        $r2 = $baseR;
        $t2LeftMax = (float) $max;
        foreach ($team2Stops as $stop) {
            $bowled = max(0.0, (float) ($stop['overs_bowled'] ?? 0));
            $lost = max(0.0, min($t2LeftMax - $bowled, (float) ($stop['overs_lost'] ?? 0)));
            $wkts = max(0, min(9, (int) ($stop['wickets_lost'] ?? 0)));
            if ($lost <= 0.0) {
                continue;
            }
            $rBefore = self::resourcePercent($t2LeftMax - $bowled, $wkts, $max);
            $rAfter = self::resourcePercent($t2LeftMax - $bowled - $lost, $wkts, $max);
            $r2 = max(0.0, $r2 - ($rBefore - $rAfter));
            $t2LeftMax = max(1.0, $t2LeftMax - $lost);
        }
        $r2 = round($r2, 2);
        $revOv = (int) max(1, round($t2LeftMax));

        if ($r2 <= $r1) {
            $par = (int) floor($score * ($r2 / max(0.01, $r1)));
        } else {
            // G50 scaling when Team 2 ends up with more resources than Team 1
            $g50 = ($max <= 20) ? 160.0 : 245.0;
            $par = (int) floor($score + ($g50 * (($r2 - $r1) / 100.0)));
        }
        $target = $par + 1;

        return [
            'team1_score'        => $score,
            'r1'                 => $r1,
            'r2'                 => $r2,
            't2_overs_available' => $revOv,
            'par_score'          => $par,
            'revised_target'     => $target,
            'summary'            => sprintf(
                'Revised target: %d in %d overs (Par: %d | R1=%.1f%%, R2=%.1f%%)',
                $target,
                $revOv,
                $par,
                $r1,
                $r2
            ),
        ];
    }
}
