<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\ScoringRepository;
use App\Repositories\StatisticsRepository;
use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Stats\LeaderboardCalculator;
use App\Services\Stats\OverSummaryCalculator;
use App\Services\Stats\PartnershipCalculator;
use App\Services\Stats\PointsAndNrrCalculator;

/**
 * Reproducible Cricket Scorecards, Standings, NRR, Leaderboards & Awards Service.
 *
 * Always prioritizes verified ball-level records (`ball_events` + `ball_dismissals`)
 * over summary/manual totals. All standings respect tournament-specific playing conditions.
 */
final class StatisticsService
{
    public const AWARD_TYPES = [
        'player_of_match'      => 'Player of the Match',
        'player_of_tournament' => 'Player of the Tournament (MVP)',
        'orange_cap'           => 'Most Runs (Orange Cap)',
        'purple_cap'           => 'Most Wickets (Purple Cap)',
        'best_batter'          => 'Best Batter',
        'best_bowler'          => 'Best Bowler',
        'best_fielder'         => 'Best Fielder',
        'emerging_player'      => 'Emerging Player',
        'fair_play'            => 'Fair Play Award',
        'custom'               => 'Custom Award',
    ];

    private StatisticsRepository $statsRepo;
    private ScoringRepository $scoringRepo;

    public function __construct(?StatisticsRepository $statsRepo = null, ?ScoringRepository $scoringRepo = null)
    {
        $this->statsRepo = $statsRepo ?? new StatisticsRepository();
        $this->scoringRepo = $scoringRepo ?? new ScoringRepository();
    }

    public function repository(): StatisticsRepository
    {
        return $this->statsRepo;
    }

    /**
     * Build complete ball-by-ball Match Scorecard (batting, bowling, extras, DNB,
     * Fall of Wickets, Partnerships, Over-by-Over Summary, Result, Awards).
     *
     * @return array<string, mixed>|null
     */
    public function getMatchScorecard(int $organizationId, string $matchUuid): ?array
    {
        $match = $this->statsRepo->findMatchForScorecard($organizationId, $matchUuid);
        if (!$match) {
            return null;
        }
        $matchId = (int) $match['id'];
        $bpo = max(1, (int) ($match['balls_per_over'] ?? 6));
        $inningsRows = $this->scoringRepo->listInnings($organizationId, $matchId);
        $pdo = Database::connection();

        $inningsCards = [];
        $totalBallEvents = 0;

        foreach ($inningsRows as $inn) {
            $innId = (int) $inn['id'];
            $events = $this->scoringRepo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $dismissals = $this->scoringRepo->listDismissalsForInnings($pdo, $organizationId, $innId);
            $activeEvents = array_values(array_filter($events, static fn (array $e): bool => empty($e['is_reversed'])));
            $totalBallEvents += count($activeEvents);

            $squadBat = $this->statsRepo->listMatchSquadNames($organizationId, $matchId, (int) $inn['batting_team_id']);
            $squadBowl = $this->statsRepo->listMatchSquadNames($organizationId, $matchId, (int) $inn['bowling_team_id']);

            $playerIds = [];
            foreach (array_merge($squadBat, $squadBowl) as $sp) {
                $playerIds[] = (int) $sp['player_id'];
            }
            foreach ($activeEvents as $ev) {
                $playerIds[] = (int) ($ev['striker_player_id'] ?? 0);
                $playerIds[] = (int) ($ev['non_striker_player_id'] ?? 0);
                $playerIds[] = (int) ($ev['bowler_player_id'] ?? 0);
            }
            foreach ($dismissals as $dList) {
                foreach ($dList as $d) {
                    $playerIds[] = (int) ($d['dismissed_player_id'] ?? 0);
                    $playerIds[] = (int) ($d['fielder_player_id'] ?? 0);
                    $playerIds[] = (int) ($d['assistant_fielder_player_id'] ?? 0);
                }
            }
            $nameMap = $this->scoringRepo->getPlayerNameMap($pdo, $organizationId, $playerIds);

            $rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, $bpo, $nameMap);
            $partnerships = PartnershipCalculator::calculate($events, $dismissals, $bpo, $nameMap);
            $overSummaries = OverSummaryCalculator::calculate($events, $dismissals, $nameMap);

            // Compute Did Not Bat list from Playing XI
            $battedIds = [];
            foreach ($rebuilt['batting'] as $bRow) {
                $battedIds[(int) $bRow['player_id']] = true;
            }
            $didNotBat = [];
            foreach ($squadBat as $sp) {
                if (!isset($battedIds[(int) $sp['player_id']])) {
                    $didNotBat[] = (string) $sp['full_name'];
                }
            }

            $inningsCards[] = [
                'innings'        => $inn,
                'state'          => $rebuilt['state'],
                'batting'        => $rebuilt['batting'],
                'bowling'        => $rebuilt['bowling'],
                'fielding'       => $rebuilt['fielding'],
                'fall_of_wickets'=> $rebuilt['fall_of_wickets'],
                'partnerships'   => $partnerships,
                'over_summary'   => $overSummaries,
                'did_not_bat'    => $didNotBat,
                'ball_count'     => count($activeEvents),
            ];
        }

        $awards = $this->statsRepo->listAwards($organizationId, (int) $match['tournament_id'], $matchId);

        return [
            'match'             => $match,
            'innings_cards'     => $inningsCards,
            'awards'            => $awards,
            'total_ball_events' => $totalBallEvents,
            'verified_source'   => $totalBallEvents > 0 ? 'ball_events' : 'none',
        ];
    }

    /**
     * Resolve qualification counts per group_id from tournament_stages and rules_json.
     *
     * @param array<string, mixed> $tournament
     * @param array<int, array<string, mixed>> $registeredTeams
     * @return array<string, int>
     */
    private function resolveQualificationMap(array $tournament, array $registeredTeams): array
    {
        $rules = [];
        if (!empty($tournament['rules_json'])) {
            $decoded = json_decode((string) $tournament['rules_json'], true);
            if (is_array($decoded)) {
                $rules = $decoded;
            }
        }
        $groupQualRules = is_array($rules['group_qualification'] ?? null) ? $rules['group_qualification'] : [];

        $map = [];
        foreach ($registeredTeams as $rt) {
            $gid = isset($rt['group_id']) && $rt['group_id'] !== null ? (int) $rt['group_id'] : 0;
            $gKey = (string) $gid;
            if (!isset($map[$gKey])) {
                if (!empty($rt['advancing_teams_count'])) {
                    $map[$gKey] = (int) $rt['advancing_teams_count'];
                } elseif (isset($groupQualRules[$gKey]['qualify_count'])) {
                    $map[$gKey] = (int) $groupQualRules[$gKey]['qualify_count'];
                }
            }
        }
        if (isset($rules['qualify_count']) && is_numeric($rules['qualify_count'])) {
            $map['default'] = max(0, (int) $rules['qualify_count']);
        }
        return $map;
    }

    /**
     * Build tournament match payloads with verified ball-level innings summaries.
     *
     * @param array<string, mixed> $tournament
     * @return array{matches: array<int, array<string, mixed>>, innings_rebuilt: int, ball_events_used: int}
     */
    private function buildVerifiedMatchSummaries(int $organizationId, array $tournament, bool $syncPlayerStats = false): array
    {
        $pdo = Database::connection();
        $tournId = (int) $tournament['id'];
        $bpo = max(1, (int) ($tournament['balls_per_over'] ?? 6));
        $matches = $this->statsRepo->listMatchesForTournament($organizationId, $tournId);
        $allInnings = $this->statsRepo->listInningsForTournament($organizationId, $tournId);

        $inningsByMatch = [];
        foreach ($allInnings as $inn) {
            $inningsByMatch[(int) $inn['match_id']][] = $inn;
        }

        $payloads = [];
        $inningsRebuilt = 0;
        $ballEventsUsed = 0;

        foreach ($matches as $m) {
            $mid = (int) $m['id'];
            $regularInnings = [];
            $isKnockoutStage = in_array((string) ($m['stage_type'] ?? ''), ['knockout', 'playoff'], true);

            foreach ($inningsByMatch[$mid] ?? [] as $inn) {
                $innId = (int) $inn['id'];
                $events = $this->scoringRepo->listAllEventsForInnings($pdo, $organizationId, $innId);
                $dismissals = $this->scoringRepo->listDismissalsForInnings($pdo, $organizationId, $innId);
                $activeEvents = array_values(array_filter($events, static fn (array $e): bool => empty($e['is_reversed'])));

                if ($activeEvents !== []) {
                    $rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, $bpo);
                    $st = $rebuilt['state'];
                    $ballEventsUsed += count($activeEvents);
                    $inningsRebuilt++;

                    if ($syncPlayerStats) {
                        $this->scoringRepo->syncPlayerMatchStats(
                            $pdo,
                            $organizationId,
                            $tournId,
                            $mid,
                            $innId,
                            (int) $inn['batting_team_id'],
                            (int) $inn['bowling_team_id'],
                            $rebuilt
                        );
                    }

                    $runs = (int) $st['total_runs'];
                    $wkts = (int) $st['wickets_lost'];
                    $legalBalls = (int) $st['legal_balls'];
                } else {
                    // Fallback only when zero ball_events exist
                    $runs = (int) ($inn['state_runs'] ?? 0);
                    $wkts = (int) ($inn['state_wickets'] ?? 0);
                    $legalBalls = (int) ($inn['state_legal_balls'] ?? 0);
                }

                // Super Over innings NEVER contribute to regular match NRR
                if (!empty($inn['is_super_over'])) {
                    continue;
                }

                $regularInnings[] = [
                    'batting_team_id' => (int) $inn['batting_team_id'],
                    'bowling_team_id' => (int) $inn['bowling_team_id'],
                    'total_runs'      => $runs,
                    'legal_balls'     => $legalBalls,
                    'wickets_lost'    => $wkts,
                    'max_legal_balls' => (int) $inn['max_legal_balls'],
                    'wickets_cap'     => max(1, (int) ($inn['state_wickets_cap'] ?? 10)),
                ];
            }

            $payloads[] = [
                'match_id'            => $mid,
                'team_a_id'           => (int) $m['team_a_id'],
                'team_b_id'           => (int) $m['team_b_id'],
                'group_id'            => $m['group_id'] !== null ? (int) $m['group_id'] : null,
                'status'              => (string) $m['status'],
                'winner_team_id'      => $m['winner_team_id'] !== null ? (int) $m['winner_team_id'] : null,
                'exclude_from_points' => $isKnockoutStage && in_array((string) ($tournament['format'] ?? ''), ['group_knockout', 'ipl_playoffs'], true),
                'regular_innings'     => $regularInnings,
            ];
        }

        return [
            'matches'          => $payloads,
            'innings_rebuilt'  => $inningsRebuilt,
            'ball_events_used' => $ballEventsUsed,
        ];
    }

    /**
     * Administrative Reproducible Recalculation Tool.
     * Rebuilds `player_match_statistics` and `points_table` transactionally from `ball_events`.
     *
     * @return array{ok: bool, message: string, status_code: int, summary?: array<string, mixed>}
     */
    public function recalculateTournament(int $organizationId, string $tournamentUuid, int $actorUserId): array
    {
        $tournament = $this->statsRepo->findTournamentByUuid($organizationId, $tournamentUuid);
        if (!$tournament) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tournament['id'];
        $registeredTeams = $this->statsRepo->listTournamentTeams($organizationId, $tournId);
        $qualMap = $this->resolveQualificationMap($tournament, $registeredTeams);

        $pdo = Database::connection();
        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $verified = $this->buildVerifiedMatchSummaries($organizationId, $tournament, true);
            $standings = PointsAndNrrCalculator::calculateStandings(
                $tournament,
                $registeredTeams,
                $verified['matches'],
                $qualMap
            );
            $this->statsRepo->replacePointsTable($pdo, $organizationId, $tournId, $standings);
            if ($ownsTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Tournament statistics recalculation failed', ['tournament_uuid' => $tournamentUuid, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not recalculate tournament statistics.', 'status_code' => 500];
        }

        Logger::audit('statistics.recalculated', 'tournaments', $tournId, null, [
            'matches_processed' => count($verified['matches']),
            'innings_rebuilt'   => $verified['innings_rebuilt'],
            'ball_events_used'  => $verified['ball_events_used'],
            'standings_rows'    => count($standings),
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => sprintf(
                'Recalculated %d standings rows & %d innings directly from %d verified ball events.',
                count($standings),
                $verified['innings_rebuilt'],
                $verified['ball_events_used']
            ),
            'status_code' => 200,
            'summary'     => [
                'matches_processed' => count($verified['matches']),
                'innings_rebuilt'   => $verified['innings_rebuilt'],
                'ball_events_used'  => $verified['ball_events_used'],
                'standings_rows'    => count($standings),
            ],
        ];
    }

    /**
     * Get grouped tournament Points Table & NRR (computed directly from verified matches).
     *
     * @return array<string, mixed>
     */
    public function getPointsTable(int $organizationId, ?string $tournamentUuid = null): array
    {
        $tournaments = $this->statsRepo->listTournaments($organizationId);
        $selected = null;
        if ($tournamentUuid !== null && $tournamentUuid !== '') {
            $selected = $this->statsRepo->findTournamentByUuid($organizationId, $tournamentUuid);
        } elseif ($tournaments !== []) {
            $selected = $tournaments[0];
        }

        if (!$selected) {
            return [
                'tournaments' => $tournaments,
                'tournament'  => null,
                'groups'      => [],
                'standings'   => [],
            ];
        }

        $tournId = (int) $selected['id'];
        $registeredTeams = $this->statsRepo->listTournamentTeams($organizationId, $tournId);
        $qualMap = $this->resolveQualificationMap($selected, $registeredTeams);
        $verified = $this->buildVerifiedMatchSummaries($organizationId, $selected, false);
        $standings = PointsAndNrrCalculator::calculateStandings(
            $selected,
            $registeredTeams,
            $verified['matches'],
            $qualMap
        );

        $groups = [];
        foreach ($standings as $row) {
            $label = $row['group_name'] !== '' ? $row['group_name'] : 'Overall Standings';
            $groups[$label][] = $row;
        }

        return [
            'tournaments'      => $tournaments,
            'tournament'       => $selected,
            'groups'           => $groups,
            'standings'        => $standings,
            'ball_events_used' => $verified['ball_events_used'],
        ];
    }

    /**
     * Get Player Statistics, Team Statistics & all 10 Leaderboards for a tournament.
     *
     * @return array<string, mixed>
     */
    public function getTournamentStatistics(
        int $organizationId,
        ?string $tournamentUuid = null,
        int $minBatInnings = 1,
        int $minBallsFaced = 1,
        int $minBallsBowled = 6
    ): array {
        $tournaments = $this->statsRepo->listTournaments($organizationId);
        $selected = null;
        if ($tournamentUuid !== null && $tournamentUuid !== '') {
            $selected = $this->statsRepo->findTournamentByUuid($organizationId, $tournamentUuid);
        } elseif ($tournaments !== []) {
            $selected = $tournaments[0];
        }

        if (!$selected) {
            return [
                'tournaments'  => $tournaments,
                'tournament'   => null,
                'players'      => [],
                'teams'        => [],
                'leaderboards' => [],
            ];
        }

        $tournId = (int) $selected['id'];
        $bpo = max(1, (int) ($selected['balls_per_over'] ?? 6));
        $statRows = $this->statsRepo->listPlayerStatsForTournament($organizationId, $tournId);
        $players = LeaderboardCalculator::aggregatePlayers($statRows, $bpo);
        $leaderboards = LeaderboardCalculator::buildLeaderboards($players, 10, $minBatInnings, $minBallsFaced, $minBallsBowled);

        // Compute Team Statistics from verified matches + standings
        $pt = $this->getPointsTable($organizationId, (string) $selected['uuid']);
        $teamStats = $this->buildTeamStatistics($organizationId, $selected, $pt['standings'], $statRows);

        usort($players, static fn (array $a, array $b): int => ($b['runs_scored'] <=> $a['runs_scored']) ?: ($b['wickets_credited'] <=> $a['wickets_credited']));

        return [
            'tournaments'  => $tournaments,
            'tournament'   => $selected,
            'players'      => $players,
            'teams'        => $teamStats,
            'leaderboards' => $leaderboards,
        ];
    }

    /**
     * @param array<string, mixed> $tournament
     * @param array<int, array<string, mixed>> $standings
     * @param array<int, array<string, mixed>> $statRows
     * @return array<int, array<string, mixed>>
     */
    private function buildTeamStatistics(int $organizationId, array $tournament, array $standings, array $statRows): array
    {
        $pdo = Database::connection();
        $tournId = (int) $tournament['id'];
        $bpo = max(1, (int) ($tournament['balls_per_over'] ?? 6));
        $inningsList = $this->statsRepo->listInningsForTournament($organizationId, $tournId);

        $map = [];
        foreach ($standings as $s) {
            $tid = (int) $s['team_id'];
            $map[$tid] = [
                'team_id'          => $tid,
                'team_name'        => $s['team_name'],
                'short_name'       => $s['short_name'],
                'played'           => (int) $s['played'],
                'won'              => (int) $s['won'],
                'lost'             => (int) $s['lost'],
                'win_pct'          => (int) $s['played'] > 0 ? round(((int) $s['won'] / (int) $s['played']) * 100, 1) : 0.0,
                'runs_scored'      => (int) $s['runs_scored'],
                'runs_conceded'    => (int) $s['runs_conceded'],
                'nrr_formatted'    => (string) $s['nrr_formatted'],
                'highest_total'    => 0,
                'lowest_total'     => null,
                'fours'            => 0,
                'sixes'            => 0,
                'wickets_taken'    => 0,
                'catches'          => 0,
            ];
        }

        foreach ($statRows as $r) {
            $tid = (int) ($r['team_id'] ?? 0);
            if (!isset($map[$tid])) {
                continue;
            }
            $map[$tid]['fours'] += (int) ($r['fours_hit'] ?? 0);
            $map[$tid]['sixes'] += (int) ($r['sixes_hit'] ?? 0);
            $map[$tid]['wickets_taken'] += (int) ($r['wickets_credited'] ?? 0);
            $map[$tid]['catches'] += (int) ($r['catches_taken'] ?? 0);
        }

        foreach ($inningsList as $inn) {
            if (!empty($inn['is_super_over']) || (string) $inn['status'] === 'pending') {
                continue;
            }
            $tid = (int) $inn['batting_team_id'];
            if (!isset($map[$tid])) {
                continue;
            }
            $events = $this->scoringRepo->listAllEventsForInnings($pdo, $organizationId, (int) $inn['id']);
            $active = array_filter($events, static fn (array $e): bool => empty($e['is_reversed']));
            if ($active !== []) {
                $rebuilt = ScorecardRebuilder::rebuild($events, [], $bpo);
                $tot = (int) $rebuilt['state']['total_runs'];
            } else {
                $tot = (int) ($inn['state_runs'] ?? 0);
            }
            if ($tot > $map[$tid]['highest_total']) {
                $map[$tid]['highest_total'] = $tot;
            }
            if ((string) $inn['status'] === 'completed') {
                if ($map[$tid]['lowest_total'] === null || $tot < $map[$tid]['lowest_total']) {
                    $map[$tid]['lowest_total'] = $tot;
                }
            }
        }

        return array_values($map);
    }

    /** @return array<string, mixed> */
    public function getAwardsPageData(int $organizationId, ?string $tournamentUuid = null): array
    {
        $tournaments = $this->statsRepo->listTournaments($organizationId);
        $selected = null;
        if ($tournamentUuid !== null && $tournamentUuid !== '') {
            $selected = $this->statsRepo->findTournamentByUuid($organizationId, $tournamentUuid);
        } elseif ($tournaments !== []) {
            $selected = $tournaments[0];
        }

        if (!$selected) {
            return [
                'tournaments' => $tournaments,
                'tournament'  => null,
                'awards'      => [],
                'suggestions' => [],
                'players'     => [],
                'teams'       => [],
                'matches'     => [],
                'award_types' => self::AWARD_TYPES,
            ];
        }

        $tournId = (int) $selected['id'];
        $bpo = max(1, (int) ($selected['balls_per_over'] ?? 6));
        $statRows = $this->statsRepo->listPlayerStatsForTournament($organizationId, $tournId);
        $aggPlayers = LeaderboardCalculator::aggregatePlayers($statRows, $bpo);

        return [
            'tournaments' => $tournaments,
            'tournament'  => $selected,
            'awards'      => $this->statsRepo->listAwards($organizationId, $tournId),
            'suggestions' => LeaderboardCalculator::suggestAwards($aggPlayers),
            'players'     => $this->statsRepo->listOrgPlayersForAward($organizationId),
            'teams'       => $this->statsRepo->listTournamentTeams($organizationId, $tournId),
            'matches'     => $this->statsRepo->listMatchesForTournament($organizationId, $tournId),
            'award_types' => self::AWARD_TYPES,
        ];
    }

    /**
     * Create a tenant-scoped tournament or match award.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, award_uuid?: string}
     */
    public function createAward(int $organizationId, array $input, int $actorUserId): array
    {
        $tournUuid = trim((string) ($input['tournament_uuid'] ?? ''));
        $tournament = $this->statsRepo->findTournamentByUuid($organizationId, $tournUuid);
        if (!$tournament) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tournament['id'];

        $awardType = trim((string) ($input['award_type'] ?? 'custom'));
        if (!array_key_exists($awardType, self::AWARD_TYPES)) {
            $awardType = 'custom';
        }
        $awardTitle = mb_substr(trim((string) ($input['award_title'] ?? '')), 0, 150);
        if ($awardTitle === '') {
            $awardTitle = self::AWARD_TYPES[$awardType];
        }

        $playerId = null;
        $playerUuid = trim((string) ($input['player_uuid'] ?? ''));
        if ($playerUuid !== '') {
            $p = $this->statsRepo->findPlayerByUuid($organizationId, $playerUuid);
            if (!$p) {
                return ['ok' => false, 'message' => 'Selected player does not belong to your organization.', 'status_code' => 422];
            }
            $playerId = (int) $p['id'];
        }

        $teamId = null;
        $teamUuid = trim((string) ($input['team_uuid'] ?? ''));
        if ($teamUuid !== '') {
            $t = $this->statsRepo->findTeamByUuid($organizationId, $teamUuid);
            if (!$t) {
                return ['ok' => false, 'message' => 'Selected team does not belong to your organization.', 'status_code' => 422];
            }
            $teamId = (int) $t['id'];
        }

        $matchId = null;
        $matchUuid = trim((string) ($input['match_uuid'] ?? ''));
        if ($matchUuid !== '') {
            $m = $this->statsRepo->findMatchForScorecard($organizationId, $matchUuid);
            if (!$m || (int) $m['tournament_id'] !== $tournId) {
                return ['ok' => false, 'message' => 'Selected match does not belong to this tournament.', 'status_code' => 422];
            }
            $matchId = (int) $m['id'];
        }

        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));

        try {
            Database::connection()->prepare(
                'INSERT INTO tournament_awards (
                    uuid, organization_id, tournament_id, match_id, player_id, team_id,
                    award_type, award_title, metric_value, notes, awarded_at_utc
                ) VALUES (
                    :uuid, :org_id, :tourn_id, :match_id, :player_id, :team_id,
                    :atype, :atitle, :metric, :notes, :now
                )'
            )->execute([
                ':uuid'     => $uuid,
                ':org_id'   => $organizationId,
                ':tourn_id' => $tournId,
                ':match_id' => $matchId,
                ':player_id'=> $playerId,
                ':team_id'  => $teamId,
                ':atype'    => $awardType,
                ':atitle'   => $awardTitle,
                ':metric'   => isset($input['metric_value']) ? mb_substr(trim((string) $input['metric_value']), 0, 60) : null,
                ':notes'    => isset($input['notes']) ? mb_substr(trim((string) $input['notes']), 0, 255) : null,
                ':now'      => utc_now(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Award creation failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not save award. Ensure team is registered in tournament.', 'status_code' => 422];
        }

        Logger::audit('award.created', 'tournament_awards', 0, null, [
            'award_uuid' => $uuid, 'tournament_id' => $tournId, 'award_title' => $awardTitle,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Award saved successfully.', 'status_code' => 201, 'award_uuid' => $uuid];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function deleteAward(int $organizationId, string $awardUuid, int $actorUserId): array
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM tournament_awards WHERE organization_id = :org_id AND uuid = :uuid'
        );
        $stmt->execute([':org_id' => $organizationId, ':uuid' => $awardUuid]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Award not found.', 'status_code' => 404];
        }
        Logger::audit('award.deleted', 'tournament_awards', 0, null, ['award_uuid' => $awardUuid], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Award removed.', 'status_code' => 200];
    }
}
