<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Services\Scoring\StrikeAndOverCalculator;

/**
 * Pure Tournament-Configurable Points Table & Net Run Rate (NRR) Calculator.
 *
 * Rules:
 * - Zero hardcoded points values; strictly uses tournament configuration:
 *   points_win, points_tie, points_no_result, points_loss, nrr_all_out_full_quota, balls_per_over.
 * - Uses integer legal balls ONLY (never float overs) for NRR math.
 * - All-out rule: when nrr_all_out_full_quota = 1 and a team is bowled out
 *   (wickets_lost >= wickets_cap), full quota max_legal_balls counts in NRR denominator
 *   for BOTH batting and bowling teams per ICC playing conditions.
 * - No-Result / Abandoned matches award points_no_result and are excluded from NRR totals.
 * - Super Over innings are excluded from NRR totals; match outcome uses final winner_team_id.
 */
final class PointsAndNrrCalculator
{
    /**
     * Calculate exact NRR from integer runs and integer legal balls.
     */
    public static function calculateNrr(
        int $runsScored,
        int $legalBallsFaced,
        int $runsConceded,
        int $legalBallsBowled,
        int $ballsPerOver = 6
    ): float {
        $bpo = max(1, $ballsPerOver);
        $forRate = $legalBallsFaced > 0 ? ($runsScored / ($legalBallsFaced / $bpo)) : 0.0;
        $againstRate = $legalBallsBowled > 0 ? ($runsConceded / ($legalBallsBowled / $bpo)) : 0.0;
        return round($forRate - $againstRate, 3);
    }

    /**
     * Determine NRR balls credited for one regular innings respecting all-out full quota rule.
     */
    public static function resolveNrrBalls(
        int $actualLegalBalls,
        int $maxLegalBalls,
        int $wicketsLost,
        int $wicketsCap,
        bool $allOutFullQuota
    ): int {
        $cap = max(1, $wicketsCap);
        $max = max(1, $maxLegalBalls);
        if ($allOutFullQuota && $wicketsLost >= $cap) {
            return $max;
        }
        return max(0, $actualLegalBalls);
    }

    /**
     * Compute full points table rows for a tournament from team registrations and match summaries.
     *
     * @param array<string, mixed> $tournamentConfig
     * @param array<int, array<string, mixed>> $registeredTeams Keys: team_id, team_name, short_name, group_id, group_name
     * @param array<int, array<string, mixed>> $matches Keys:
     *   team_a_id, team_b_id, status, winner_team_id, group_id, is_knockout (optional),
     *   regular_innings => array<int, array{batting_team_id, bowling_team_id, total_runs, legal_balls, wickets_lost, max_legal_balls, wickets_cap}>
     * @param array<string, mixed> $qualificationByGroupId Map group_id (or 'all') => advancing count
     * @return array<int, array<string, mixed>>
     */
    public static function calculateStandings(
        array $tournamentConfig,
        array $registeredTeams,
        array $matches,
        array $qualificationByGroupId = []
    ): array {
        $ptsWin = (float) ($tournamentConfig['points_win'] ?? 2.0);
        $ptsTie = (float) ($tournamentConfig['points_tie'] ?? 1.0);
        $ptsNr = (float) ($tournamentConfig['points_no_result'] ?? 1.0);
        $ptsLoss = (float) ($tournamentConfig['points_loss'] ?? 0.0);
        $bpo = max(1, (int) ($tournamentConfig['balls_per_over'] ?? 6));
        $allOutFullQuota = !isset($tournamentConfig['nrr_all_out_full_quota']) || (int) $tournamentConfig['nrr_all_out_full_quota'] === 1;

        $rows = [];
        foreach ($registeredTeams as $t) {
            $tid = (int) $t['team_id'];
            $gid = isset($t['group_id']) && $t['group_id'] !== null && (int) $t['group_id'] > 0 ? (int) $t['group_id'] : null;
            $key = ($gid ?? 0) . ':' . $tid;
            $rows[$key] = [
                'team_id'            => $tid,
                'team_name'          => (string) ($t['team_name'] ?? ('Team #' . $tid)),
                'short_name'         => (string) ($t['short_name'] ?? ''),
                'team_uuid'          => (string) ($t['team_uuid'] ?? ''),
                'group_id'           => $gid,
                'group_name'         => (string) ($t['group_name'] ?? ''),
                'played'             => 0,
                'won'                => 0,
                'lost'               => 0,
                'tied'               => 0,
                'no_result'          => 0,
                'points'             => 0.0,
                'runs_scored'        => 0,
                'legal_balls_faced'  => 0,
                'overs_faced_text'   => '0.0',
                'runs_conceded'      => 0,
                'legal_balls_bowled' => 0,
                'overs_bowled_text'  => '0.0',
                'nrr'                => 0.0,
                'nrr_formatted'      => '+0.000',
                'position'           => 0,
                'is_qualified'       => false,
            ];
        }

        // Fast lookup when a match omits group_id or team belongs to group
        $findKey = static function (int $teamId, ?int $matchGroupId) use (&$rows): ?string {
            if ($matchGroupId !== null && $matchGroupId > 0) {
                $candidate = $matchGroupId . ':' . $teamId;
                if (isset($rows[$candidate])) {
                    return $candidate;
                }
            }
            foreach ($rows as $k => $r) {
                if ((int) $r['team_id'] === $teamId) {
                    return $k;
                }
            }
            return null;
        };

        $countedStatuses = ['completed', 'tied', 'no_result', 'abandoned'];

        foreach ($matches as $m) {
            $status = (string) ($m['status'] ?? '');
            if (!in_array($status, $countedStatuses, true)) {
                continue;
            }
            // Optionally exclude pure knockout matches if flagged
            if (!empty($m['exclude_from_points'])) {
                continue;
            }

            $groupId = isset($m['group_id']) && $m['group_id'] !== null && (int) $m['group_id'] > 0 ? (int) $m['group_id'] : null;
            $keyA = $findKey((int) $m['team_a_id'], $groupId);
            $keyB = $findKey((int) $m['team_b_id'], $groupId);
            if ($keyA === null || $keyB === null || $keyA === $keyB) {
                continue;
            }

            $rows[$keyA]['played'] += 1;
            $rows[$keyB]['played'] += 1;

            if ($status === 'no_result' || $status === 'abandoned') {
                $rows[$keyA]['no_result'] += 1;
                $rows[$keyB]['no_result'] += 1;
                $rows[$keyA]['points'] += $ptsNr;
                $rows[$keyB]['points'] += $ptsNr;
                continue; // No Result / Abandoned NEVER affects NRR
            }

            if ($status === 'tied') {
                $rows[$keyA]['tied'] += 1;
                $rows[$keyB]['tied'] += 1;
                $rows[$keyA]['points'] += $ptsTie;
                $rows[$keyB]['points'] += $ptsTie;
            } elseif ($status === 'completed') {
                $winnerId = (int) ($m['winner_team_id'] ?? 0);
                if ($winnerId === (int) $m['team_a_id']) {
                    $rows[$keyA]['won'] += 1;
                    $rows[$keyA]['points'] += $ptsWin;
                    $rows[$keyB]['lost'] += 1;
                    $rows[$keyB]['points'] += $ptsLoss;
                } elseif ($winnerId === (int) $m['team_b_id']) {
                    $rows[$keyB]['won'] += 1;
                    $rows[$keyB]['points'] += $ptsWin;
                    $rows[$keyA]['lost'] += 1;
                    $rows[$keyA]['points'] += $ptsLoss;
                } else {
                    // Fallback if completed without winner_team_id => treat as tie
                    $rows[$keyA]['tied'] += 1;
                    $rows[$keyB]['tied'] += 1;
                    $rows[$keyA]['points'] += $ptsTie;
                    $rows[$keyB]['points'] += $ptsTie;
                }
            }

            // Accumulate regular innings (never Super Overs) into NRR totals
            foreach ($m['regular_innings'] ?? [] as $inn) {
                $batKey = $findKey((int) $inn['batting_team_id'], $groupId);
                $bowlKey = $findKey((int) $inn['bowling_team_id'], $groupId);
                if ($batKey === null || $bowlKey === null) {
                    continue;
                }
                $runs = max(0, (int) ($inn['total_runs'] ?? 0));
                $actualBalls = max(0, (int) ($inn['legal_balls'] ?? 0));
                $maxBalls = max(1, (int) ($inn['max_legal_balls'] ?? ($bpo * 20)));
                $wkts = max(0, (int) ($inn['wickets_lost'] ?? 0));
                $wcap = max(1, (int) ($inn['wickets_cap'] ?? 10));

                $nrrBalls = self::resolveNrrBalls($actualBalls, $maxBalls, $wkts, $wcap, $allOutFullQuota);

                $rows[$batKey]['runs_scored'] += $runs;
                $rows[$batKey]['legal_balls_faced'] += $nrrBalls;
                $rows[$bowlKey]['runs_conceded'] += $runs;
                $rows[$bowlKey]['legal_balls_bowled'] += $nrrBalls;
            }
        }

        // Compute NRR and formatted overs
        foreach ($rows as &$row) {
            $row['points'] = round($row['points'], 2);
            $row['overs_faced_text'] = StrikeAndOverCalculator::formatOvers($row['legal_balls_faced'], $bpo);
            $row['overs_bowled_text'] = StrikeAndOverCalculator::formatOvers($row['legal_balls_bowled'], $bpo);
            $row['nrr'] = self::calculateNrr(
                $row['runs_scored'],
                $row['legal_balls_faced'],
                $row['runs_conceded'],
                $row['legal_balls_bowled'],
                $bpo
            );
            $row['nrr_formatted'] = ($row['nrr'] >= 0 ? '+' : '') . number_format($row['nrr'], 3, '.', '');
        }
        unset($row);

        // Sort within each group scope
        $grouped = [];
        foreach ($rows as $row) {
            $gKey = (string) ($row['group_id'] ?? 0);
            $grouped[$gKey][] = $row;
        }

        $final = [];
        foreach ($grouped as $gKey => $list) {
            usort($list, static function (array $a, array $b): int {
                if ($b['points'] !== $a['points']) return $b['points'] <=> $a['points'];
                if ($b['nrr'] !== $a['nrr']) return $b['nrr'] <=> $a['nrr'];
                if ($b['won'] !== $a['won']) return $b['won'] <=> $a['won'];
                if ($b['runs_scored'] !== $a['runs_scored']) return $b['runs_scored'] <=> $a['runs_scored'];
                return strcmp($a['team_name'], $b['team_name']);
            });

            $qualCount = 0;
            if (isset($qualificationByGroupId[$gKey])) {
                $qualCount = max(0, (int) $qualificationByGroupId[$gKey]);
            } elseif (isset($qualificationByGroupId['default'])) {
                $qualCount = max(0, (int) $qualificationByGroupId['default']);
            }

            foreach ($list as $idx => $item) {
                $item['position'] = $idx + 1;
                $item['is_qualified'] = ($qualCount > 0 && ($idx + 1) <= $qualCount);
                $final[] = $item;
            }
        }

        return $final;
    }
}
