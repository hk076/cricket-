<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Event-Sourcing Scorecard & Innings State Rebuilder.
 *
 * Deterministically reconstructs complete innings totals, strike state,
 * free-hit status, batting scorecard, bowling scorecard, fielding stats,
 * fall of wickets, and recent balls solely from `ball_events` + `ball_dismissals`.
 * Reversed events (`is_reversed = 1`) are excluded cleanly.
 */
final class ScorecardRebuilder
{
    /**
     * @param array<int, array<string, mixed>> $events Ordered ASC by event_seq
     * @param array<int, array<int, array<string, mixed>>> $dismissalsByEventId
     * @param array<int, string> $playerNames Map player_id => full_name
     * @return array<string, mixed>
     */
    public static function rebuild(
        array $events,
        array $dismissalsByEventId = [],
        int $ballsPerOver = 6,
        array $playerNames = [],
        ?int $initialStrikerId = null,
        ?int $initialNonStrikerId = null,
        ?int $initialBowlerId = null
    ): array {
        $bpo = max(1, $ballsPerOver);
        $totalRuns = 0;
        $wicketsLost = 0;
        $legalBalls = 0;
        $extrasTotal = 0;
        $wides = 0;
        $noBalls = 0;
        $byes = 0;
        $legByes = 0;
        $penalties = 0;
        $fours = 0;
        $sixes = 0;
        $lastEventSeq = 0;
        $freeHitPending = 0;

        $strikerId = $initialStrikerId;
        $nonStrikerId = $initialNonStrikerId;
        $currentBowlerId = $initialBowlerId;
        $previousOverBowlerId = null;

        /** @var array<int, array<string, mixed>> $batting */
        $batting = [];
        /** @var array<int, array<string, mixed>> $bowling */
        $bowling = [];
        /** @var array<int, array<string, int>> $fielding */
        $fielding = [];
        $fallOfWickets = [];
        $recentBalls = [];

        $overRunsTracker = [];
        $overLegalTracker = [];
        $overBowlerTracker = [];

        $ensureBatter = static function (int $pid) use (&$batting, $playerNames): void {
            if ($pid <= 0) return;
            if (!isset($batting[$pid])) {
                $batting[$pid] = [
                    'player_id'         => $pid,
                    'player_name'       => $playerNames[$pid] ?? "Player #{$pid}",
                    'batting_position'  => count($batting) + 1,
                    'runs_scored'       => 0,
                    'balls_faced'       => 0,
                    'fours_hit'         => 0,
                    'sixes_hit'         => 0,
                    'is_out'            => 0,
                    'dismissal_summary' => 'not out',
                    'strike_rate'       => 0.0,
                ];
            }
        };

        $ensureBowler = static function (int $pid) use (&$bowling, $playerNames): void {
            if ($pid <= 0) return;
            if (!isset($bowling[$pid])) {
                $bowling[$pid] = [
                    'player_id'          => $pid,
                    'player_name'        => $playerNames[$pid] ?? "Player #{$pid}",
                    'legal_balls_bowled' => 0,
                    'overs_text'         => '0.0',
                    'maidens_bowled'     => 0,
                    'runs_conceded'      => 0,
                    'wickets_credited'   => 0,
                    'wides_bowled'       => 0,
                    'no_balls_bowled'    => 0,
                    'economy'            => 0.0,
                ];
            }
        };

        $ensureFielder = static function (int $pid) use (&$fielding): void {
            if ($pid <= 0) return;
            if (!isset($fielding[$pid])) {
                $fielding[$pid] = [
                    'catches_taken'     => 0,
                    'stumpings_made'    => 0,
                    'run_outs_direct'   => 0,
                    'run_outs_assisted' => 0,
                ];
            }
        };

        foreach ($events as $ev) {
            if (!empty($ev['is_reversed'])) {
                continue;
            }

            $seq = (int) ($ev['event_seq'] ?? 0);
            if ($seq > $lastEventSeq) {
                $lastEventSeq = $seq;
            }

            $sId = (int) ($ev['striker_player_id'] ?? 0);
            $nsId = (int) ($ev['non_striker_player_id'] ?? 0);
            $bwId = (int) ($ev['bowler_player_id'] ?? 0);
            $extraType = (string) ($ev['extra_type'] ?? 'none');
            $isLegal = (int) ($ev['is_legal_delivery'] ?? 1);
            $runsBatter = (int) ($ev['runs_batter'] ?? 0);
            $runsExtra = (int) ($ev['runs_extra'] ?? 0);
            $runsPenalty = (int) ($ev['runs_penalty'] ?? 0);
            $evTotal = (int) ($ev['total_runs'] ?? ($runsBatter + $runsExtra + $runsPenalty));
            $isFour = (int) ($ev['is_boundary_four'] ?? 0);
            $isSix = (int) ($ev['is_boundary_six'] ?? 0);
            $overNo = (int) ($ev['over_number'] ?? 0);

            $strikerId = $sId > 0 ? $sId : $strikerId;
            $nonStrikerId = $nsId > 0 ? $nsId : $nonStrikerId;
            $currentBowlerId = $bwId > 0 ? $bwId : $currentBowlerId;

            if ($sId > 0) $ensureBatter($sId);
            if ($nsId > 0) $ensureBatter($nsId);
            if ($bwId > 0) $ensureBowler($bwId);

            $totalRuns += $evTotal;
            $extrasTotal += $runsExtra + $runsPenalty;
            $fours += $isFour;
            $sixes += $isSix;

            $countsBallFaced = !in_array($extraType, ['wide', 'penalty'], true);
            $runsForStrike = 0;
            $bowlerConceded = 0;

            switch ($extraType) {
                case 'wide':
                    $wides += $runsExtra;
                    $bowlerConceded = $runsExtra;
                    $runsForStrike = max(0, $runsExtra - 1);
                    if ($bwId > 0) $bowling[$bwId]['wides_bowled'] += 1;
                    // Free hit persists through wides
                    break;
                case 'no_ball':
                    $noBalls += $runsExtra;
                    $bowlerConceded = 1 + $runsBatter;
                    $runsForStrike = $runsBatter + max(0, $runsExtra - 1);
                    if ($bwId > 0) $bowling[$bwId]['no_balls_bowled'] += 1;
                    $freeHitPending = 1;
                    break;
                case 'bye':
                    $byes += $runsExtra;
                    $runsForStrike = $runsExtra;
                    $freeHitPending = 0;
                    break;
                case 'leg_bye':
                    $legByes += $runsExtra;
                    $runsForStrike = $runsExtra;
                    $freeHitPending = 0;
                    break;
                case 'penalty':
                    $penalties += $runsPenalty;
                    break;
                default:
                    $bowlerConceded = $runsBatter;
                    $runsForStrike = $runsBatter;
                    $freeHitPending = 0;
                    break;
            }

            if ($sId > 0) {
                $batting[$sId]['runs_scored'] += $runsBatter;
                if ($countsBallFaced) {
                    $batting[$sId]['balls_faced'] += 1;
                }
                $batting[$sId]['fours_hit'] += $isFour;
                $batting[$sId]['sixes_hit'] += $isSix;
            }

            if ($bwId > 0) {
                $bowling[$bwId]['runs_conceded'] += $bowlerConceded;
                if ($isLegal === 1) {
                    $bowling[$bwId]['legal_balls_bowled'] += 1;
                }
            }

            $overCompleted = false;
            if ($isLegal === 1) {
                $legalBalls += 1;
                $overLegalTracker[$overNo] = ($overLegalTracker[$overNo] ?? 0) + 1;
                $overBowlerTracker[$overNo] = $bwId;
                if (($legalBalls % $bpo) === 0) {
                    $overCompleted = true;
                    $previousOverBowlerId = $bwId;
                }
            }
            if ($extraType !== 'bye' && $extraType !== 'leg_bye' && $extraType !== 'penalty') {
                $overRunsTracker[$overNo] = ($overRunsTracker[$overNo] ?? 0) + $bowlerConceded;
            } else {
                $overRunsTracker[$overNo] = ($overRunsTracker[$overNo] ?? 0);
            }

            // Process dismissals linked to this event
            $evId = (int) ($ev['id'] ?? 0);
            $evDismissals = $dismissalsByEventId[$evId] ?? ($ev['dismissals'] ?? []);
            $dismissedPid = null;
            $hasWicketLabel = false;

            foreach ($evDismissals as $d) {
                $dType = (string) ($d['dismissal_type'] ?? '');
                $dPid = (int) ($d['dismissed_player_id'] ?? 0);
                $fPid = (int) ($d['fielder_player_id'] ?? 0);
                $afPid = (int) ($d['assistant_fielder_player_id'] ?? 0);
                $bCred = !empty($d['bowler_credited']);
                $hasWicketLabel = true;
                $dismissedPid = $dPid;

                if ($dPid > 0) {
                    $ensureBatter($dPid);
                    if (WicketValidator::countsAsTeamWicket($dType)) {
                        $wicketsLost += 1;
                        $batting[$dPid]['is_out'] = 1;
                        $fallOfWickets[] = [
                            'wicket_number' => $wicketsLost,
                            'runs'          => $totalRuns,
                            'overs'         => StrikeAndOverCalculator::formatOvers($legalBalls, $bpo),
                            'player_id'     => $dPid,
                            'player_name'   => $playerNames[$dPid] ?? "Player #{$dPid}",
                            'dismissal'     => $dType,
                        ];
                    }
                    $batting[$dPid]['dismissal_summary'] = ucwords(str_replace('_', ' ', $dType));
                }

                if ($bCred && $bwId > 0) {
                    $bowling[$bwId]['wickets_credited'] += 1;
                }

                if ($dType === 'caught' || $dType === 'caught_and_bowled') {
                    $catcher = $fPid > 0 ? $fPid : ($dType === 'caught_and_bowled' ? $bwId : 0);
                    if ($catcher > 0) {
                        $ensureFielder($catcher);
                        $fielding[$catcher]['catches_taken'] += 1;
                    }
                } elseif ($dType === 'stumped' && $fPid > 0) {
                    $ensureFielder($fPid);
                    $fielding[$fPid]['stumpings_made'] += 1;
                } elseif ($dType === 'run_out' && $fPid > 0) {
                    $ensureFielder($fPid);
                    if ($afPid > 0) {
                        $fielding[$fPid]['run_outs_assisted'] += 1;
                        $ensureFielder($afPid);
                        $fielding[$afPid]['run_outs_assisted'] += 1;
                    } else {
                        $fielding[$fPid]['run_outs_direct'] += 1;
                    }
                }
            }

            // Compute next striker / non-striker after this event
            $rotated = StrikeAndOverCalculator::rotateStrike(
                $sId,
                $nsId,
                $runsForStrike,
                $overCompleted,
                $dismissedPid,
                null,
                false
            );
            $strikerId = $rotated['striker_id'];
            $nonStrikerId = $rotated['non_striker_id'];

            // Build short badge label for recent balls strip
            $badge = self::formatBallBadge($extraType, $runsBatter, $runsExtra, $runsPenalty, $hasWicketLabel);
            $recentBalls[] = [
                'event_id'    => $evId,
                'event_uuid'  => (string) ($ev['uuid'] ?? ''),
                'event_seq'   => $seq,
                'over_label'  => $overNo . '.' . ($ev['ball_in_over'] ?? 0),
                'label'       => $badge,
                'is_wicket'   => $hasWicketLabel,
                'is_boundary' => ($isFour === 1 || $isSix === 1),
                'extra_type'  => $extraType,
                'total_runs'  => $evTotal,
            ];
        }

        // Compute maidens strictly from completed overs
        foreach ($overLegalTracker as $ovNo => $ballsInOv) {
            if ($ballsInOv >= $bpo && ($overRunsTracker[$ovNo] ?? 0) === 0) {
                $ovBowler = $overBowlerTracker[$ovNo] ?? 0;
                if ($ovBowler > 0 && isset($bowling[$ovBowler])) {
                    $bowling[$ovBowler]['maidens_bowled'] += 1;
                }
            }
        }

        // Finalize batting strike rates & bowling overs/economies
        foreach ($batting as &$bRow) {
            $bf = (int) $bRow['balls_faced'];
            $bRow['strike_rate'] = $bf > 0 ? round(($bRow['runs_scored'] / $bf) * 100, 2) : 0.0;
        }
        unset($bRow);

        foreach ($bowling as &$bwRow) {
            $lb = (int) $bwRow['legal_balls_bowled'];
            $bwRow['overs_text'] = StrikeAndOverCalculator::formatOvers($lb, $bpo);
            $bwRow['economy'] = StrikeAndOverCalculator::calculateRunRate((int) $bwRow['runs_conceded'], $lb, $bpo);
        }
        unset($bwRow);

        return [
            'state' => [
                'last_event_seq'           => $lastEventSeq,
                'total_runs'               => $totalRuns,
                'wickets_lost'             => $wicketsLost,
                'legal_balls'              => $legalBalls,
                'overs_text'               => StrikeAndOverCalculator::formatOvers($legalBalls, $bpo),
                'run_rate'                 => StrikeAndOverCalculator::calculateRunRate($totalRuns, $legalBalls, $bpo),
                'extras_total'             => $extrasTotal,
                'wides'                    => $wides,
                'no_balls'                 => $noBalls,
                'byes'                     => $byes,
                'leg_byes'                 => $legByes,
                'penalties'                => $penalties,
                'fours'                    => $fours,
                'sixes'                    => $sixes,
                'striker_player_id'        => $strikerId,
                'non_striker_player_id'    => $nonStrikerId,
                'current_bowler_player_id' => $currentBowlerId,
                'previous_over_bowler_id'  => $previousOverBowlerId,
                'free_hit_pending'         => $freeHitPending,
                'at_start_of_new_over'     => ($legalBalls > 0 && ($legalBalls % $bpo) === 0),
            ],
            'batting'         => array_values($batting),
            'bowling'         => array_values($bowling),
            'fielding'        => $fielding,
            'fall_of_wickets' => $fallOfWickets,
            'recent_balls'    => array_slice($recentBalls, -18),
        ];
    }

    public static function formatBallBadge(string $extraType, int $runsBatter, int $runsExtra, int $runsPenalty, bool $isWicket): string
    {
        if ($isWicket) {
            if ($extraType === 'wide') return 'W+Wd';
            if ($extraType === 'no_ball') return 'W+Nb';
            return 'W';
        }
        return match ($extraType) {
            'wide'    => $runsExtra > 1 ? ($runsExtra - 1) . 'Wd' : 'Wd',
            'no_ball' => $runsBatter > 0 ? $runsBatter . '+Nb' : 'Nb',
            'bye'     => $runsExtra . 'B',
            'leg_bye' => $runsExtra . 'Lb',
            'penalty' => '+' . $runsPenalty . 'P',
            default   => $runsBatter === 0 ? '•' : (string) $runsBatter,
        };
    }
}
