<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Run, Extra, Legal Delivery & Free-Hit Calculator.
 */
final class RunAndExtraCalculator
{
    public const EXTRA_TYPES = ['none', 'wide', 'no_ball', 'bye', 'leg_bye', 'penalty'];

    /**
     * Compute exact normalized run and legality attributes for a delivery.
     *
     * @param array<string, mixed> $rules Keys: wide_runs, no_ball_runs, free_hit_on_no_ball
     * @return array{
     *   extra_type: string,
     *   is_legal_delivery: int,
     *   is_free_hit_ball: int,
     *   free_hit_next: int,
     *   runs_batter: int,
     *   runs_extra: int,
     *   runs_penalty: int,
     *   total_runs: int,
     *   runs_for_strike_swap: int,
     *   runs_conceded_by_bowler: int,
     *   counts_as_ball_faced: bool,
     *   is_boundary_four: int,
     *   is_boundary_six: int,
     *   wide_runs_bucket: int,
     *   no_ball_runs_bucket: int,
     *   bye_runs_bucket: int,
     *   leg_bye_runs_bucket: int,
     *   penalty_runs_bucket: int
     * }
     */
    public static function calculate(
        string $extraType,
        int $runsBatterInput,
        int $runsExtraInput,
        int $runsPenaltyInput,
        bool $isBoundary,
        bool $isCurrentFreeHit,
        array $rules = []
    ): array {
        $widePenalty = max(1, (int) ($rules['wide_runs'] ?? 1));
        $noBallPenalty = max(1, (int) ($rules['no_ball_runs'] ?? 1));
        $freeHitEnabled = !isset($rules['free_hit_on_no_ball']) || (int) $rules['free_hit_on_no_ball'] === 1;

        $runsBatter = 0;
        $runsExtra = 0;
        $runsPenalty = max(0, $runsPenaltyInput);
        $isLegal = 1;
        $runsForStrike = 0;
        $bowlerConceded = 0;
        $countsBallFaced = true;
        $isFour = 0;
        $isSix = 0;
        $wideBucket = 0;
        $nbBucket = 0;
        $byeBucket = 0;
        $lbBucket = 0;
        $freeHitNext = 0;

        switch ($extraType) {
            case 'wide':
                $isLegal = 0;
                $countsBallFaced = false;
                $additional = max(0, $runsExtraInput);
                $runsExtra = $widePenalty + $additional;
                $wideBucket = $runsExtra;
                $runsForStrike = $additional; // Only additional runs crossed swap strike
                $bowlerConceded = $runsExtra;
                $freeHitNext = $isCurrentFreeHit ? 1 : 0; // Carries over on wide
                break;

            case 'no_ball':
                $isLegal = 0;
                $countsBallFaced = true;
                $runsBatter = max(0, $runsBatterInput);
                $additional = max(0, $runsExtraInput); // e.g., bye/leg-bye ran off no-ball
                $runsExtra = $noBallPenalty + $additional;
                $nbBucket = $runsExtra;
                $runsForStrike = $runsBatter + $additional;
                $bowlerConceded = $noBallPenalty + $runsBatter;
                $isFour = ($runsBatter === 4 && $isBoundary) ? 1 : 0;
                $isSix = ($runsBatter === 6 && $isBoundary) ? 1 : 0;
                $freeHitNext = $freeHitEnabled ? 1 : ($isCurrentFreeHit ? 1 : 0);
                break;

            case 'bye':
                $isLegal = 1;
                $countsBallFaced = true;
                $runsExtra = max(0, $runsExtraInput);
                $byeBucket = $runsExtra;
                $runsForStrike = $runsExtra;
                $bowlerConceded = 0;
                $freeHitNext = 0;
                break;

            case 'leg_bye':
                $isLegal = 1;
                $countsBallFaced = true;
                $runsExtra = max(0, $runsExtraInput);
                $lbBucket = $runsExtra;
                $runsForStrike = $runsExtra;
                $bowlerConceded = 0;
                $freeHitNext = 0;
                break;

            case 'penalty':
                $isLegal = 0;
                $countsBallFaced = false;
                $runsPenalty = max(1, $runsPenaltyInput > 0 ? $runsPenaltyInput : 5);
                $runsForStrike = 0;
                $bowlerConceded = 0;
                $freeHitNext = $isCurrentFreeHit ? 1 : 0;
                break;

            case 'none':
            default:
                $extraType = 'none';
                $isLegal = 1;
                $countsBallFaced = true;
                $runsBatter = max(0, $runsBatterInput);
                $runsForStrike = $runsBatter;
                $bowlerConceded = $runsBatter;
                $isFour = ($runsBatter === 4 && $isBoundary) ? 1 : 0;
                $isSix = ($runsBatter === 6 && $isBoundary) ? 1 : 0;
                $freeHitNext = 0;
                break;
        }

        $totalRuns = $runsBatter + $runsExtra + $runsPenalty;

        return [
            'extra_type'              => $extraType,
            'is_legal_delivery'       => $isLegal,
            'is_free_hit_ball'        => $isCurrentFreeHit ? 1 : 0,
            'free_hit_next'           => $freeHitNext,
            'runs_batter'             => $runsBatter,
            'runs_extra'              => $runsExtra,
            'runs_penalty'            => $runsPenalty,
            'total_runs'              => $totalRuns,
            'runs_for_strike_swap'    => $runsForStrike,
            'runs_conceded_by_bowler' => $bowlerConceded,
            'counts_as_ball_faced'    => $countsBallFaced,
            'is_boundary_four'        => $isFour,
            'is_boundary_six'         => $isSix,
            'wide_runs_bucket'        => $wideBucket,
            'no_ball_runs_bucket'     => $nbBucket,
            'bye_runs_bucket'         => $byeBucket,
            'leg_bye_runs_bucket'     => $lbBucket,
            'penalty_runs_bucket'     => $runsPenalty,
        ];
    }
}
