<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Phase 16 — Pure, testable IPL Pro Engine helpers:
 * - IPL-style MVP / Fantasy Points Engine
 * - Powerplay / Bowler Over Cap / Over-Rate Penalty Calculators
 * - Cricbuzz-style Rich Auto-Commentary Generator
 * - Live Broadcast Alert Detector (4 / 6 / W / 50 / 100 / Hat-Trick)
 * - Real Ball-by-Ball Win Probability Curve Builder
 * - Recent Form Strip (W / L / T / NR)
 */
final class IplProHelper
{
    public const SHOT_TYPES = [
        'cover_drive'   => 'Cover Drive',
        'straight_drive'=> 'Straight Drive',
        'pull_shot'     => 'Pull Shot',
        'hook_shot'     => 'Hook Shot',
        'cut_shot'      => 'Cut Shot',
        'sweep'         => 'Sweep',
        'lofted_six'    => 'Lofted Drive',
        'flick'         => 'Wrist Flick',
        'upper_cut'     => 'Upper Cut',
        'helicopter'    => 'Helicopter',
        'scoop'         => 'Scoop / Ramp',
        'edge'          => 'Edge',
        'defensive'     => 'Defensive',
        'other'         => 'Other',
    ];

    /**
     * Compute IPL-style MVP / Fantasy Points for a player's aggregated stats.
     *
     * @param array<string, mixed> $s
     */
    public static function calculateMvpPoints(array $s): float
    {
        $runs = (int) ($s['runs_scored'] ?? $s['runs'] ?? 0);
        $balls = (int) ($s['balls_faced'] ?? $s['balls'] ?? 0);
        $fours = (int) ($s['fours_hit'] ?? $s['fours'] ?? 0);
        $sixes = (int) ($s['sixes_hit'] ?? $s['sixes'] ?? 0);
        $wkts = (int) ($s['wickets_credited'] ?? $s['wickets'] ?? 0);
        $maidens = (int) ($s['maidens_bowled'] ?? $s['maidens'] ?? 0);
        $conceded = (int) ($s['runs_conceded'] ?? 0);
        $ballsBowled = (int) ($s['legal_balls_bowled'] ?? $s['balls_bowled'] ?? 0);
        $catches = (int) ($s['catches_taken'] ?? $s['catches'] ?? 0);
        $stumpings = (int) ($s['stumpings_made'] ?? $s['stumpings'] ?? 0);
        $runOuts = (int) ($s['run_outs_direct'] ?? 0) + (int) ($s['run_outs_assisted'] ?? 0);

        $pts = 0.0;
        // Batting points
        $pts += $runs * 1.0;
        $pts += $fours * 1.0;
        $pts += $sixes * 2.0;
        if ($runs >= 100) {
            $pts += 16.0;
        } elseif ($runs >= 50) {
            $pts += 8.0;
        } elseif ($runs >= 30) {
            $pts += 4.0;
        }
        if ($balls >= 10) {
            $sr = ($runs / $balls) * 100.0;
            if ($sr >= 170) $pts += 6.0;
            elseif ($sr >= 150) $pts += 4.0;
            elseif ($sr >= 130) $pts += 2.0;
            elseif ($sr < 70) $pts -= 4.0;
        }

        // Bowling points
        $pts += $wkts * 25.0;
        $pts += $maidens * 12.0;
        if ($wkts >= 5) {
            $pts += 16.0;
        } elseif ($wkts >= 4) {
            $pts += 8.0;
        } elseif ($wkts >= 3) {
            $pts += 4.0;
        }
        if ($ballsBowled >= 12) {
            $eco = ($conceded / $ballsBowled) * 6.0;
            if ($eco < 5.0) $pts += 6.0;
            elseif ($eco < 6.0) $pts += 4.0;
            elseif ($eco < 7.0) $pts += 2.0;
            elseif ($eco >= 11.0) $pts -= 4.0;
        }

        // Fielding points
        $pts += $catches * 8.0;
        $pts += $stumpings * 12.0;
        $pts += $runOuts * 6.0;

        return round($pts, 1);
    }

    /**
     * @return array{is_powerplay: bool, label: string, max_fielders_outside: int}
     */
    public static function detectPowerplay(int $overNumberZeroIndexed, int $powerplayOvers = 6): array
    {
        $ovDisplay = $overNumberZeroIndexed + 1;
        $isP1 = $powerplayOvers > 0 && $ovDisplay <= $powerplayOvers;
        return [
            'is_powerplay'         => $isP1,
            'label'                => $isP1 ? "P1 (1–{$powerplayOvers})" : 'Field Open',
            'max_fielders_outside' => $isP1 ? 2 : 5,
        ];
    }

    public static function isBowlerOverCapReached(int $bowlerLegalBalls, ?int $maxOversPerBowler, int $ballsPerOver = 6): bool
    {
        if ($maxOversPerBowler === null || $maxOversPerBowler <= 0) {
            return false;
        }
        return $bowlerLegalBalls >= ($maxOversPerBowler * max(1, $ballsPerOver));
    }

    /**
     * IPL T20 benchmark: 4.25 minutes per over (85 mins for 20 overs).
     *
     * @return array{expected_overs: float, actual_overs: float, behind_minutes: int, penalty_active: bool}
     */
    public static function calculateOverRateStatus(int $legalBalls, int $elapsedMinutes, int $oversPerInnings = 20): array
    {
        $minsPerOver = ($oversPerInnings <= 20) ? 4.25 : 4.2;
        $actualOvers = round($legalBalls / 6.0, 2);
        $expectedOvers = round(min($oversPerInnings, $elapsedMinutes / $minsPerOver), 2);
        $behindOvers = max(0.0, $expectedOvers - $actualOvers);
        $behindMins = (int) round($behindOvers * $minsPerOver);
        return [
            'expected_overs' => $expectedOvers,
            'actual_overs'   => $actualOvers,
            'behind_minutes' => $behindMins,
            'penalty_active' => $behindMins >= 5,
        ];
    }

    /**
     * Auto-generate a Cricbuzz-style commentary line from ball event data.
     *
     * @param array<string, mixed> $ball
     */
    public static function generateRichCommentary(array $ball, string $batter = 'Batter', string $bowler = 'Bowler'): string
    {
        $runs = (int) ($ball['runs_batter'] ?? 0);
        $extra = (string) ($ball['extra_type'] ?? 'none');
        $isWkt = !empty($ball['is_wicket']);
        $shot = (string) ($ball['shot_type'] ?? '');
        $shotLabel = self::SHOT_TYPES[$shot] ?? '';
        $speed = isset($ball['ball_speed_kmph']) && (float) $ball['ball_speed_kmph'] > 0
            ? sprintf(' (%.1f km/h)', (float) $ball['ball_speed_kmph'])
            : '';

        if ($isWkt) {
            return "{$bowler} to {$batter}{$speed} — OUT!! Huge breakthrough, the crowd erupts!";
        }
        if ($extra === 'wide') {
            return "{$bowler} to {$batter}{$speed} — Wide ball, pushed down the leg/off channel.";
        }
        if ($extra === 'no_ball') {
            return "{$bowler} to {$batter}{$speed} — NO BALL! Overstepped — Free Hit coming up!";
        }
        if (!empty($ball['is_boundary_six']) || $runs === 6) {
            $how = $shotLabel !== '' ? " with a thunderous {$shotLabel}" : ' deep into the stands';
            return "{$bowler} to {$batter}{$speed} — SIX!! Crushed{$how}!";
        }
        if (!empty($ball['is_boundary_four']) || $runs === 4) {
            $how = $shotLabel !== '' ? " off a crisp {$shotLabel}" : ' past the diving fielder';
            return "{$bowler} to {$batter}{$speed} — FOUR! Timed sweetly{$how}!";
        }
        if ($runs === 0) {
            return "{$bowler} to {$batter}{$speed} — dot ball, good discipline in the channel.";
        }
        return "{$bowler} to {$batter}{$speed} — {$runs} run" . ($runs === 1 ? '' : 's') . ($shotLabel !== '' ? " via {$shotLabel}." : ' worked into the gap.');
    }

    /**
     * Detect live broadcast lower-third celebration banner trigger.
     *
     * @param array<string, mixed> $latestBall
     * @param int $batterRuns
     * @param int $consecutiveWickets
     * @return array{kind: string, title: string, subtitle: string, color: string}|null
     */
    public static function detectBroadcastAlert(array $latestBall, int $batterRuns = 0, int $consecutiveWickets = 0): ?array
    {
        if (!empty($latestBall['is_wicket'])) {
            if ($consecutiveWickets >= 3) {
                return ['kind' => 'hat_trick', 'title' => 'HAT-TRICK!!', 'subtitle' => 'Three wickets in three legal balls!', 'color' => '#dc2626'];
            }
            return ['kind' => 'wicket', 'title' => 'WICKET!', 'subtitle' => (string) ($latestBall['commentary_text'] ?? 'Timber! Huge wicket falls!'), 'color' => '#dc2626'];
        }
        if ($batterRuns >= 100 && $batterRuns - (int) ($latestBall['runs_batter'] ?? 0) < 100) {
            return ['kind' => 'century', 'title' => 'CENTURY! 100', 'subtitle' => 'Magnificent hundred raised under lights!', 'color' => '#eab308'];
        }
        if ($batterRuns >= 50 && $batterRuns - (int) ($latestBall['runs_batter'] ?? 0) < 50) {
            return ['kind' => 'fifty', 'title' => 'HALF-CENTURY! 50', 'subtitle' => 'Brilliant fifty brought up in style!', 'color' => '#f59e0b'];
        }
        if (!empty($latestBall['is_boundary_six'])) {
            return ['kind' => 'six', 'title' => 'MASSIVE SIX!', 'subtitle' => (string) ($latestBall['commentary_text'] ?? 'Sent sailing into the crowd!'), 'color' => '#ea580c'];
        }
        if (!empty($latestBall['is_boundary_four'])) {
            return ['kind' => 'four', 'title' => 'BOUNDARY — 4!', 'subtitle' => (string) ($latestBall['commentary_text'] ?? 'Raced away to the fence!'), 'color' => '#0284c7'];
        }
        return null;
    }

    /**
     * Build a smooth Win Probability series (0..100 for chasing team) over 2nd innings overs.
     *
     * @param array<int, array{over: int, runs: int, wickets: int}> $chaseOvers
     * @return array<int, array{over: int, win_prob_chase: int}>
     */
    public static function buildWinProbabilityCurve(array $chaseOvers, int $target, int $maxOvers): array
    {
        if ($target <= 0 || $maxOvers <= 0) {
            return [];
        }
        $points = [['over' => 0, 'win_prob_chase' => 50]];
        $cumWkts = 0;
        foreach ($chaseOvers as $pt) {
            $ov = max(1, (int) ($pt['over'] ?? 1));
            $runs = (int) ($pt['runs'] ?? 0);
            $cumWkts += (int) ($pt['wickets'] ?? 0);
            $runsNeed = max(0, $target - $runs);
            if ($runsNeed === 0) {
                $points[] = ['over' => $ov, 'win_prob_chase' => 100];
                continue;
            }
            $ovLeft = max(0.1, $maxOvers - $ov);
            $rrr = $runsNeed / $ovLeft;
            $parRrr = $target / max(1, $maxOvers);
            $wktsLeft = max(0, 10 - $cumWkts);
            if ($wktsLeft === 0) {
                $points[] = ['over' => $ov, 'win_prob_chase' => 0];
                continue;
            }
            // Balanced logistic estimate from RRR pressure & wickets in hand
            $z = (($parRrr - $rrr) * 0.42) + (($wktsLeft - 5) * 0.28);
            $prob = (int) round(100.0 / (1.0 + exp(-$z)));
            $points[] = ['over' => $ov, 'win_prob_chase' => max(2, min(98, $prob))];
        }
        return $points;
    }

    /**
     * Format last N match results into W/L/T/NR form badges.
     *
     * @param array<int, string> $results
     * @return array<int, string>
     */
    public static function buildFormStrip(array $results, int $limit = 5): array
    {
        $out = [];
        foreach (array_slice($results, 0, max(1, $limit)) as $r) {
            $u = strtoupper(trim($r));
            if (in_array($u, ['W', 'L', 'T', 'NR'], true)) {
                $out[] = $u;
            }
        }
        return $out;
    }
}
