<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Innings Completion & Match Result Calculator.
 */
final class MatchResultCalculator
{
    public static function shouldEndInnings(
        int $totalRuns,
        int $wicketsLost,
        int $legalBalls,
        int $maxLegalBalls,
        int $wicketsCap = 10,
        ?int $targetRuns = null
    ): bool {
        if ($targetRuns !== null && $totalRuns >= $targetRuns) {
            return true;
        }
        if ($wicketsLost >= max(1, $wicketsCap)) {
            return true;
        }
        if ($legalBalls >= max(1, $maxLegalBalls)) {
            return true;
        }
        return false;
    }

    /**
     * Compute final match outcome after both innings (or Super Over innings) finish.
     *
     * @return array{
     *   status: string,
     *   winner_team_id: int|null,
     *   win_margin_runs: int|null,
     *   win_margin_wickets: int|null,
     *   result_summary: string
     * }
     */
    public static function computeResult(
        int $firstTeamId,
        string $firstTeamName,
        int $firstRuns,
        int $secondTeamId,
        string $secondTeamName,
        int $secondRuns,
        int $secondWicketsLost,
        int $wicketsCap = 10,
        bool $isSuperOver = false
    ): array {
        $suffix = $isSuperOver ? ' (Super Over)' : '';

        if ($secondRuns > $firstRuns) {
            $marginWickets = max(1, $wicketsCap - $secondWicketsLost);
            return [
                'status'             => 'completed',
                'winner_team_id'     => $secondTeamId,
                'win_margin_runs'    => null,
                'win_margin_wickets' => $marginWickets,
                'result_summary'     => sprintf('%s won by %d wicket%s%s', $secondTeamName, $marginWickets, $marginWickets === 1 ? '' : 's', $suffix),
            ];
        }

        if ($firstRuns > $secondRuns) {
            $marginRuns = $firstRuns - $secondRuns;
            return [
                'status'             => 'completed',
                'winner_team_id'     => $firstTeamId,
                'win_margin_runs'    => $marginRuns,
                'win_margin_wickets' => null,
                'result_summary'     => sprintf('%s won by %d run%s%s', $firstTeamName, $marginRuns, $marginRuns === 1 ? '' : 's', $suffix),
            ];
        }

        return [
            'status'             => 'tied',
            'winner_team_id'     => null,
            'win_margin_runs'    => null,
            'win_margin_wickets' => null,
            'result_summary'     => 'Match Tied' . $suffix,
        ];
    }
}
