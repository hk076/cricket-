<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Strike Rotation & Over Completion Calculator.
 * Operates exclusively on integer legal ball counts (NEVER float overs).
 */
final class StrikeAndOverCalculator
{
    /**
     * Format integer legal balls into cricket overs display text (e.g. 5 => '0.5', 6 => '1.0').
     */
    public static function formatOvers(int $legalBalls, int $ballsPerOver = 6): string
    {
        $bpo = max(1, $ballsPerOver);
        $safeBalls = max(0, $legalBalls);
        return intdiv($safeBalls, $bpo) . '.' . ($safeBalls % $bpo);
    }

    /**
     * Calculate exact run rate (runs per over) from integer runs and integer legal balls.
     */
    public static function calculateRunRate(int $totalRuns, int $legalBalls, int $ballsPerOver = 6): float
    {
        if ($legalBalls <= 0) {
            return 0.0;
        }
        $overs = $legalBalls / max(1, $ballsPerOver);
        return round($totalRuns / $overs, 2);
    }

    /**
     * Compute next legal ball count, over index (0-based), ball-in-over (1..bpo),
     * and whether this delivery completed an over.
     *
     * @return array{legal_ball_number: int, over_number: int, ball_in_over: int, over_completed: bool}
     */
    public static function computeBallCoordinates(int $currentLegalBalls, int $isLegalDelivery, int $ballsPerOver = 6): array
    {
        $bpo = max(1, $ballsPerOver);
        if ($isLegalDelivery === 1) {
            $nextLegal = $currentLegalBalls + 1;
            $overNumber = intdiv($nextLegal - 1, $bpo);
            $ballInOver = (($nextLegal - 1) % $bpo) + 1;
            return [
                'legal_ball_number' => $nextLegal,
                'over_number'       => $overNumber,
                'ball_in_over'      => $ballInOver,
                'over_completed'    => ($nextLegal % $bpo) === 0,
            ];
        }

        // Illegal delivery remains attached to the current in-progress over
        return [
            'legal_ball_number' => $currentLegalBalls,
            'over_number'       => intdiv($currentLegalBalls, $bpo),
            'ball_in_over'      => ($currentLegalBalls % $bpo),
            'over_completed'    => false,
        ];
    }

    /**
     * Determine next striker & non-striker after a delivery and optional wicket.
     *
     * @return array{striker_id: int|null, non_striker_id: int|null}
     */
    public static function rotateStrike(
        int $strikerId,
        int $nonStrikerId,
        int $runsForStrikeSwap,
        bool $overCompleted,
        ?int $dismissedPlayerId = null,
        ?int $incomingBatterId = null,
        bool $crossedOnWicket = false
    ): array {
        $nextStriker = $strikerId;
        $nextNonStriker = $nonStrikerId;

        // Odd runs crossed swaps ends
        if (($runsForStrikeSwap % 2) === 1) {
            [$nextStriker, $nextNonStriker] = [$nextNonStriker, $nextStriker];
        }

        // Replace dismissed batter (if any) before end-of-over swap
        if ($dismissedPlayerId !== null) {
            if ($nextStriker === $dismissedPlayerId) {
                $nextStriker = $incomingBatterId;
            } elseif ($nextNonStriker === $dismissedPlayerId) {
                $nextNonStriker = $incomingBatterId;
            }

            // Explicit run-out crossing override
            if ($crossedOnWicket) {
                [$nextStriker, $nextNonStriker] = [$nextNonStriker, $nextStriker];
            }
        }

        // End of over swaps ends again
        if ($overCompleted) {
            [$nextStriker, $nextNonStriker] = [$nextNonStriker, $nextStriker];
        }

        return [
            'striker_id'     => $nextStriker,
            'non_striker_id' => $nextNonStriker,
        ];
    }
}
