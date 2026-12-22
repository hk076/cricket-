<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Rain / DLS-Inspired Revised Target Calculator (Pure PHP — T20 & Limited Overs).
 * Uses a smooth standard-style resource curve matching overs left & wickets lost.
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

        // Standard ICC-like exponential decay model normalized to maxOvers
        $wicketFactor = pow(max(0.0, (10 - $w) / 10), 0.72);
        $b = 0.035 * (50.0 / $max);
        $maxRes = 1.0 - exp(-$b * $max);
        $curRes = (1.0 - exp(-$b * $ov)) * $wicketFactor;
        return round(max(0.0, min(100.0, ($curRes / max(0.0001, $maxRes)) * 100.0)), 2);
    }

    /**
     * Compute revised par score and target for a rain-shortened chase.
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
        $score = max(0, $team1Score);
        $max = max(1, min(50, $maxOvers));
        $revOv = max(1, min($max, $team2RevisedOvers));
        $bowled = max(0.0, min((float) $revOv, $oversBowledBeforeStop));
        $wLost = max(0, min(9, $wicketsLostAtStop));

        $r1 = self::resourcePercent((float) $max, 0, $max);
        if ($bowled <= 0.0) {
            $r2 = self::resourcePercent((float) $revOv, 0, $max);
        } else {
            $rBefore = self::resourcePercent($max - $bowled, $wLost, $max);
            $rAfter = self::resourcePercent(max(0.0, $revOv - $bowled), $wLost, $max);
            $r2 = round(max(0.0, $r1 - ($rBefore - $rAfter)), 2);
        }

        if ($r2 <= $r1) {
            $par = (int) floor($score * ($r2 / max(0.01, $r1)));
        } else {
            // Rare G50 scaling when Team 2 has more resources
            $g50 = ($max <= 20) ? 160.0 : 245.0;
            $par = (int) floor($score + ($g50 * (($r2 - $r1) / 100.0)));
        }
        $target = $par + 1;

        return [
            'team1_score'    => $score,
            'r1'             => $r1,
            'r2'             => $r2,
            'par_score'      => $par,
            'revised_target' => $target,
            'summary'        => sprintf(
                'Revised target: %d in %d overs (Par: %d | Resources: R1=%.1f%%, R2=%.1f%%)',
                $target,
                $revOv,
                $par,
                $r1,
                $r2
            ),
        ];
    }
}
