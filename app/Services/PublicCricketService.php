<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Repositories\PublicCricketRepository;
use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Stats\LeaderboardCalculator;
use App\Services\Stats\OverSummaryCalculator;
use App\Services\Stats\PartnershipCalculator;
use App\Services\Stats\PointsAndNrrCalculator;

/**
 * Public Cricket Website Service (Phase 10).
 *
 * Reuses existing Phase 8/9 pure calculation engines (ScorecardRebuilder,
 * PartnershipCalculator, OverSummaryCalculator, PointsAndNrrCalculator,
 * LeaderboardCalculator) with zero duplicate business logic, short-TTL
 * file caching, and strict removal of private organizer fields.
 */
final class PublicCricketService
{
    public const CACHE_TTL_LIVE    = 5;
    public const CACHE_TTL_LIST    = 20;
    public const CACHE_TTL_PROFILE = 60;

    private const FORBIDDEN_PUBLIC_KEYS = [
        'email',
        'phone',
        'manager_phone',
        'password_hash',
        'settings_json',
        'recorded_by_user_id',
        'created_by_user_id',
        'organization_id',
    ];

    public function __construct(
        private readonly PublicCricketRepository $repo = new PublicCricketRepository(),
        private readonly PublicCache $cache = new PublicCache()
    ) {
    }

    /** @return array<string, mixed> */
    public function getHomepageData(): array
    {
        return $this->cache->remember('public:home', self::CACHE_TTL_LIST, function (): array {
            $counts = $this->repo->getPublicSummaryCounts();
            $live = $this->attachInningsScores(
                $this->repo->listPublicMatchesByStatuses(['live', 'innings_break', 'super_over', 'toss'], 'm.scheduled_at_utc DESC, m.id DESC', 6)
            );
            $upcoming = $this->attachInningsScores(
                $this->repo->listPublicMatchesByStatuses(['scheduled', 'postponed'], 'COALESCE(m.scheduled_at_utc, \'2099-12-31\') ASC, m.id ASC', 6)
            );
            $completed = $this->attachInningsScores(
                $this->repo->listPublicMatchesByStatuses(['completed', 'tied', 'no_result', 'abandoned'], 'COALESCE(m.completed_at_utc, m.scheduled_at_utc, m.updated_at) DESC, m.id DESC', 6)
            );
            $tournaments = $this->hydrateTournaments($this->repo->listPublicTournaments('', '', 6));

            return [
                'counts'      => $counts,
                'live'        => $live,
                'upcoming'    => $upcoming,
                'completed'   => $completed,
                'tournaments' => $tournaments,
            ];
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function getLiveMatches(string $search = ''): array
    {
        $cacheKey = 'public:live:' . md5(strtolower(trim($search)));
        return $this->cache->remember($cacheKey, self::CACHE_TTL_LIVE, function () use ($search): array {
            $rows = $this->repo->listPublicMatchesByStatuses(
                ['live', 'innings_break', 'super_over', 'toss'],
                'FIELD(m.status, \'live\', \'super_over\', \'innings_break\', \'toss\'), COALESCE(m.scheduled_at_utc, m.updated_at) DESC',
                40,
                0,
                $search
            );
            return $this->attachInningsScores($rows);
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function getUpcomingMatches(string $search = ''): array
    {
        $cacheKey = 'public:upcoming:' . md5(strtolower(trim($search)));
        return $this->cache->remember($cacheKey, self::CACHE_TTL_LIST, function () use ($search): array {
            $rows = $this->repo->listPublicMatchesByStatuses(
                ['scheduled', 'postponed'],
                'COALESCE(m.scheduled_at_utc, \'2099-12-31\') ASC, m.id ASC',
                40,
                0,
                $search
            );
            return $this->attachInningsScores($rows);
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function getCompletedMatches(string $search = ''): array
    {
        $cacheKey = 'public:results:' . md5(strtolower(trim($search)));
        return $this->cache->remember($cacheKey, self::CACHE_TTL_LIST, function () use ($search): array {
            $rows = $this->repo->listPublicMatchesByStatuses(
                ['completed', 'tied', 'no_result', 'abandoned'],
                'COALESCE(m.completed_at_utc, m.scheduled_at_utc, m.updated_at) DESC, m.id DESC',
                40,
                0,
                $search
            );
            return $this->attachInningsScores($rows);
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function getTournamentListing(string $search = '', string $statusFilter = ''): array
    {
        $cacheKey = 'public:tournaments:' . md5(strtolower(trim($search)) . '|' . $statusFilter);
        return $this->cache->remember($cacheKey, self::CACHE_TTL_LIST, function () use ($search, $statusFilter): array {
            return $this->hydrateTournaments($this->repo->listPublicTournaments($search, $statusFilter, 48));
        });
    }

    /** @return array<string, mixed>|null */
    public function getTournamentDetail(string $uuid): ?array
    {
        if (!self::isValidUuid($uuid)) {
            return null;
        }
        return $this->cache->remember('public:tourn:' . $uuid, self::CACHE_TTL_LIST, function () use ($uuid): ?array {
            $t = $this->repo->findPublicTournamentByUuid($uuid);
            if ($t === null) {
                return null;
            }
            $orgId = (int) $t['organization_id'];
            $tournId = (int) $t['id'];
            $bpo = max(1, (int) ($t['balls_per_over'] ?? 6));

            $hydrated = $this->hydrateTournaments([$t])[0];
            $teams = $this->repo->listPublicTournamentTeams($orgId, $tournId);
            $matches = $this->attachInningsScores($this->repo->listPublicTournamentMatches($orgId, $tournId));
            $awards = $this->repo->listPublicAwards($orgId, $tournId);
            $statRows = $this->repo->listPublicTournamentPlayerStats($orgId, $tournId);
            $aggregated = LeaderboardCalculator::aggregatePlayers($statRows, $bpo);
            $leaderboards = LeaderboardCalculator::buildLeaderboards($aggregated, 5);
            $standings = $this->computeStandings($t, $teams, $this->repo->listPublicTournamentMatches($orgId, $tournId), $this->repo->listPublicTournamentInnings($orgId, $tournId));

            return self::stripPrivateKeys([
                'tournament'   => $hydrated,
                'teams'        => $teams,
                'matches'      => array_slice($matches, 0, 12),
                'standings'    => array_slice($standings, 0, 8),
                'leaderboards' => $leaderboards,
                'awards'       => $awards,
            ]);
        });
    }

    /** @return array<string, mixed>|null */
    public function getTournamentFixtures(string $uuid): ?array
    {
        if (!self::isValidUuid($uuid)) {
            return null;
        }
        return $this->cache->remember('public:fixtures:' . $uuid, self::CACHE_TTL_LIST, function () use ($uuid): ?array {
            $t = $this->repo->findPublicTournamentByUuid($uuid);
            if ($t === null) {
                return null;
            }
            $orgId = (int) $t['organization_id'];
            $tournId = (int) $t['id'];
            $matches = $this->attachInningsScores($this->repo->listPublicTournamentMatches($orgId, $tournId));

            return self::stripPrivateKeys([
                'tournament' => $this->hydrateTournaments([$t])[0],
                'matches'    => $matches,
            ]);
        });
    }

    /** @return array<string, mixed>|null */
    public function getTournamentPointsTable(string $uuid): ?array
    {
        if (!self::isValidUuid($uuid)) {
            return null;
        }
        return $this->cache->remember('public:points:' . $uuid, self::CACHE_TTL_LIST, function () use ($uuid): ?array {
            $t = $this->repo->findPublicTournamentByUuid($uuid);
            if ($t === null) {
                return null;
            }
            $orgId = (int) $t['organization_id'];
            $tournId = (int) $t['id'];
            $teams = $this->repo->listPublicTournamentTeams($orgId, $tournId);
            $matches = $this->repo->listPublicTournamentMatches($orgId, $tournId);
            $innings = $this->repo->listPublicTournamentInnings($orgId, $tournId);
            $standings = $this->computeStandings($t, $teams, $matches, $innings);

            return self::stripPrivateKeys([
                'tournament' => $this->hydrateTournaments([$t])[0],
                'standings'  => $standings,
            ]);
        });
    }

    /** @return array<string, mixed>|null */
    public function getTeamProfile(string $uuid): ?array
    {
        if (!self::isValidUuid($uuid)) {
            return null;
        }
        return $this->cache->remember('public:team:' . $uuid, self::CACHE_TTL_PROFILE, function () use ($uuid): ?array {
            $team = $this->repo->findPublicTeamByUuid($uuid);
            if ($team === null) {
                return null;
            }
            $orgId = (int) $team['organization_id'];
            $teamId = (int) $team['id'];

            return self::stripPrivateKeys([
                'team'        => $team,
                'squad'       => $this->repo->listPublicTeamSquad($orgId, $teamId),
                'tournaments' => $this->repo->listPublicTeamTournaments($orgId, $teamId),
                'matches'     => $this->attachInningsScores($this->repo->listPublicTeamMatches($orgId, $teamId, 15)),
            ]);
        });
    }

    /** @return array<string, mixed>|null */
    public function getPlayerProfile(string $uuid): ?array
    {
        if (!self::isValidUuid($uuid)) {
            return null;
        }
        return $this->cache->remember('public:player:' . $uuid, self::CACHE_TTL_PROFILE, function () use ($uuid): ?array {
            $player = $this->repo->findPublicPlayerByUuid($uuid);
            if ($player === null) {
                return null;
            }
            $orgId = (int) $player['organization_id'];
            $playerId = (int) $player['id'];
            $statRows = $this->repo->listPublicPlayerStatRows($orgId, $playerId);
            $aggregated = LeaderboardCalculator::aggregatePlayers($statRows, 6);
            $career = $aggregated[0] ?? [
                'matches_played'     => 0,
                'batting_innings'    => 0,
                'not_outs'           => 0,
                'runs_scored'        => 0,
                'balls_faced'        => 0,
                'highest_score_text' => '—',
                'batting_average'    => 0.0,
                'strike_rate'        => 0.0,
                'fours_hit'          => 0,
                'sixes_hit'          => 0,
                'fifties'            => 0,
                'hundreds'           => 0,
                'bowling_innings'    => 0,
                'overs_bowled_text'  => '0.0',
                'maidens_bowled'     => 0,
                'runs_conceded'      => 0,
                'wickets_credited'   => 0,
                'best_figures_text'  => '—',
                'economy'            => 0.0,
                'bowling_average'    => 0.0,
                'catches_taken'      => 0,
                'stumpings_made'     => 0,
            ];

            return self::stripPrivateKeys([
                'player' => $player,
                'career' => $career,
                'teams'  => $this->repo->listPublicPlayerTeams($orgId, $playerId),
            ]);
        });
    }

    /**
     * Full verified public match scorecard (identical math to Phase 9, privacy-stripped).
     *
     * @return array<string, mixed>|null
     */
    public function getMatchScorecard(string $matchUuid): ?array
    {
        if (!self::isValidUuid($matchUuid)) {
            return null;
        }
        $match = $this->repo->findPublicMatchByUuid($matchUuid);
        if ($match === null) {
            return null;
        }
        $status = (string) ($match['status'] ?? '');
        $ttl = in_array($status, ['live', 'innings_break', 'super_over'], true) ? self::CACHE_TTL_LIVE : self::CACHE_TTL_LIST;

        return $this->cache->remember('public:scorecard:' . $matchUuid, $ttl, function () use ($match): array {
            return $this->buildMatchCenterPayload($match, true);
        });
    }

    /**
     * Complete Live Match Center payload (used for initial HTML render & AJAX polling).
     *
     * @return array<string, mixed>|null
     */
    public function getLiveMatchCenter(string $matchUuid, bool $compact = false): ?array
    {
        if (!self::isValidUuid($matchUuid)) {
            return null;
        }
        $cacheKey = 'public:match:' . $matchUuid . ($compact ? ':c' : ':f');
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $match = $this->repo->findPublicMatchByUuid($matchUuid);
        if ($match === null) {
            return null;
        }
        $payload = $this->buildMatchCenterPayload($match, !$compact);
        $status = (string) ($match['status'] ?? '');
        $ttl = in_array($status, ['live', 'innings_break', 'super_over'], true) ? self::CACHE_TTL_LIVE : self::CACHE_TTL_LIST;
        $this->cache->set($cacheKey, $payload, $ttl);
        return $payload;
    }

    /**
     * Build full Match Center & Scorecard state from verified `ball_events`.
     *
     * @param array<string, mixed> $match
     * @return array<string, mixed>
     */
    private function buildMatchCenterPayload(array $match, bool $includeFullScorecard): array
    {
        $orgId = (int) $match['organization_id'];
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) ($match['balls_per_over'] ?? 6));

        $inningsRows = $this->repo->listPublicInningsForMatch($orgId, $matchId);
        $inningsCards = [];
        $totalBallEvents = 0;

        $activeCard = null;
        foreach ($inningsRows as $inn) {
            $innId = (int) $inn['id'];
            $events = $this->repo->listEventsForInnings($orgId, $innId);
            $dismissalsByEvent = $this->repo->listDismissalsForInnings($orgId, $innId);
            $totalBallEvents += count($events);

            $playerIds = [];
            foreach ($events as $ev) {
                $playerIds[] = (int) $ev['striker_player_id'];
                $playerIds[] = (int) $ev['non_striker_player_id'];
                $playerIds[] = (int) $ev['bowler_player_id'];
            }
            foreach ($dismissalsByEvent as $dList) {
                foreach ($dList as $d) {
                    $playerIds[] = (int) $d['dismissed_player_id'];
                    if (!empty($d['bowler_player_id'])) $playerIds[] = (int) $d['bowler_player_id'];
                    if (!empty($d['fielder_player_id'])) $playerIds[] = (int) $d['fielder_player_id'];
                }
            }
            if (!empty($inn['striker_player_id'])) $playerIds[] = (int) $inn['striker_player_id'];
            if (!empty($inn['non_striker_player_id'])) $playerIds[] = (int) $inn['non_striker_player_id'];
            if (!empty($inn['current_bowler_player_id'])) $playerIds[] = (int) $inn['current_bowler_player_id'];

            $squadRows = $this->repo->listMatchSquadPublic($orgId, $matchId, (int) $inn['batting_team_id']);
            foreach ($squadRows as $sr) {
                $playerIds[] = (int) $sr['player_id'];
            }
            $playerNames = $this->repo->listPlayerNamesByIds($orgId, $playerIds);

            $rebuilt = ScorecardRebuilder::rebuild(
                $events,
                $dismissalsByEvent,
                $bpo,
                $playerNames,
                isset($inn['striker_player_id']) ? (int) $inn['striker_player_id'] : null,
                isset($inn['non_striker_player_id']) ? (int) $inn['non_striker_player_id'] : null,
                isset($inn['current_bowler_player_id']) ? (int) $inn['current_bowler_player_id'] : null
            );

            $partnerships = PartnershipCalculator::calculate($events, $dismissalsByEvent, $bpo, $playerNames);
            $overSummary = OverSummaryCalculator::calculate($events, $dismissalsByEvent, $playerNames);

            $battedIds = array_map(static fn (array $r): int => (int) $r['player_id'], $rebuilt['batting']);
            $didNotBat = [];
            foreach ($squadRows as $sr) {
                $pid = (int) $sr['player_id'];
                if (!in_array($pid, $battedIds, true)) {
                    $didNotBat[] = (string) $sr['full_name'];
                }
            }

            // Commentary (newest first, latest 20 balls)
            $commentary = [];
            $recentEvents = array_slice($events, -20);
            for ($i = count($recentEvents) - 1; $i >= 0; $i--) {
                $ev = $recentEvents[$i];
                $evId = (int) ($ev['id'] ?? 0);
                $evDism = $dismissalsByEvent[$evId] ?? [];
                $isWicket = $evDism !== [];
                $badge = ScorecardRebuilder::formatBallBadge(
                    (string) ($ev['extra_type'] ?? 'none'),
                    (int) ($ev['runs_batter'] ?? 0),
                    (int) ($ev['runs_extra'] ?? 0),
                    (int) ($ev['runs_penalty'] ?? 0),
                    $isWicket
                );
                $commentary[] = [
                    'event_seq'   => (int) ($ev['event_seq'] ?? 0),
                    'over_label'  => ((int) ($ev['over_number'] ?? 0)) . '.' . ((int) ($ev['ball_in_over'] ?? 0)),
                    'badge'       => $badge,
                    'is_wicket'   => $isWicket,
                    'is_boundary' => (!empty($ev['is_boundary_four']) || !empty($ev['is_boundary_six'])),
                    'extra_type'  => (string) ($ev['extra_type'] ?? 'none'),
                    'text'        => self::buildBallCommentary($ev, $evDism, $playerNames),
                ];
            }

            $card = [
                'innings' => [
                    'innings_number'     => (int) $inn['innings_number'],
                    'is_super_over'      => (int) $inn['is_super_over'],
                    'batting_team_uuid'  => (string) $inn['batting_team_uuid'],
                    'batting_team_name'  => (string) $inn['batting_team_name'],
                    'batting_team_short' => (string) $inn['batting_team_short'],
                    'bowling_team_uuid'  => (string) $inn['bowling_team_uuid'],
                    'bowling_team_name'  => (string) $inn['bowling_team_name'],
                    'bowling_team_short' => (string) $inn['bowling_team_short'],
                    'max_legal_balls'    => (int) $inn['max_legal_balls'],
                    'target_runs'        => $inn['target_runs'] !== null ? (int) $inn['target_runs'] : null,
                    'status'             => (string) $inn['status'],
                    'state_version'      => (int) ($inn['state_version'] ?? 0),
                ],
                'state'           => $rebuilt['state'],
                'batting'         => $rebuilt['batting'],
                'bowling'         => $rebuilt['bowling'],
                'fall_of_wickets' => $rebuilt['fall_of_wickets'],
                'partnerships'    => $partnerships,
                'over_summary'    => $overSummary,
                'did_not_bat'     => $didNotBat,
                'recent_balls'    => array_slice($rebuilt['recent_balls'], -6),
                'commentary'      => $commentary,
            ];

            $inningsCards[] = $card;
            $activeCard = $card;
        }

        // Current batting/bowling snapshot & required run rate for Live Match Center
        $live = [
            'has_innings'     => $activeCard !== null,
            'batting_team'    => null,
            'bowling_team'    => null,
            'score_text'      => '0/0',
            'overs_text'      => '0.0',
            'run_rate'        => 0.0,
            'required_rr'     => null,
            'target_runs'     => null,
            'runs_needed'     => null,
            'balls_remaining' => null,
            'striker'         => null,
            'non_striker'     => null,
            'bowler'          => null,
            'partnership'     => null,
            'last_six'        => [],
            'commentary'      => [],
            'state_version'   => 0,
        ];

        if ($activeCard !== null) {
            $st = $activeCard['state'];
            $inn = $activeCard['innings'];
            $runs = (int) $st['total_runs'];
            $wkts = (int) $st['wickets_lost'];
            $legal = (int) $st['legal_balls'];
            $maxBalls = max(1, (int) $inn['max_legal_balls']);
            $target = $inn['target_runs'];

            $strikerRow = null;
            $nonStrikerRow = null;
            $sId = (int) ($st['striker_player_id'] ?? 0);
            $nsId = (int) ($st['non_striker_player_id'] ?? 0);
            foreach ($activeCard['batting'] as $b) {
                if ((int) $b['player_id'] === $sId) $strikerRow = $b;
                if ((int) $b['player_id'] === $nsId) $nonStrikerRow = $b;
            }
            $bowlerRow = null;
            $bwId = (int) ($st['current_bowler_player_id'] ?? 0);
            foreach ($activeCard['bowling'] as $bw) {
                if ((int) $bw['player_id'] === $bwId) $bowlerRow = $bw;
            }

            $psList = $activeCard['partnerships'];
            $activePs = $psList !== [] ? $psList[count($psList) - 1] : null;

            $rrr = null;
            $runsNeeded = null;
            $ballsLeft = max(0, $maxBalls - $legal);
            if ($target !== null && $target > 0) {
                $runsNeeded = max(0, $target - $runs);
                if (self::isChaseLive((string) ($match['status'] ?? ''), (string) ($inn['status'] ?? ''), (int) $target, $runs, $ballsLeft, $wkts)) {
                    $rrr = self::calculateRequiredRunRate((int) $target, $runs, $legal, $maxBalls, $bpo);
                } else {
                    $runsNeeded = null;
                }
            }

            $live = [
                'has_innings'     => true,
                'batting_team'    => $inn['batting_team_name'],
                'bowling_team'    => $inn['bowling_team_name'],
                'innings_number'  => $inn['innings_number'],
                'score_text'      => $runs . '/' . $wkts,
                'total_runs'      => $runs,
                'wickets_lost'    => $wkts,
                'overs_text'      => (string) $st['overs_text'],
                'run_rate'        => (float) $st['run_rate'],
                'required_rr'     => $rrr,
                'target_runs'     => $target,
                'runs_needed'     => $runsNeeded,
                'balls_remaining' => $ballsLeft,
                'striker'         => $strikerRow,
                'non_striker'     => $nonStrikerRow,
                'bowler'          => $bowlerRow,
                'partnership'     => $activePs,
                'last_six'        => $activeCard['recent_balls'],
                'commentary'      => $activeCard['commentary'],
                'state_version'   => (int) $inn['state_version'],
            ];
        }

        $matchStatus = (string) ($match['status'] ?? 'scheduled');
        $pollIntervalMs = self::resolvePollIntervalMs($matchStatus);

        $inningsBriefs = [];
        foreach ($inningsCards as $ic) {
            $inningsBriefs[] = [
                'innings_number'     => $ic['innings']['innings_number'],
                'is_super_over'      => $ic['innings']['is_super_over'],
                'batting_team_name'  => $ic['innings']['batting_team_name'],
                'batting_team_short' => $ic['innings']['batting_team_short'],
                'total_runs'         => $ic['state']['total_runs'],
                'wickets_lost'       => $ic['state']['wickets_lost'],
                'overs_text'         => $ic['state']['overs_text'],
                'run_rate'           => $ic['state']['run_rate'],
            ];
        }

        $awards = $this->repo->listPublicAwards($orgId, $tournId, $matchId);
        $streams = [];
        try {
            $streams = (new StreamingService())->getPublicStreamsForMatch($orgId, $matchId);
        } catch (\Throwable) {
            $streams = [];
        }

        $result = [
            'match' => [
                'uuid'               => (string) $match['uuid'],
                'match_number'       => $match['match_number'] !== null ? (int) $match['match_number'] : null,
                'title'              => (string) ($match['title'] ?? ''),
                'status'             => $matchStatus,
                'status_label'       => ucwords(str_replace('_', ' ', $matchStatus)),
                'overs_per_innings'  => (int) ($match['overs_per_innings'] ?? 20),
                'balls_per_over'     => $bpo,
                'scheduled_at_utc'   => $match['scheduled_at_utc'] ?? null,
                'result_summary'     => (string) ($match['result_summary'] ?? ''),
                'toss_winner_name'   => (string) ($match['toss_winner_name'] ?? ''),
                'toss_decision'      => (string) ($match['toss_decision'] ?? ''),
                'winner_name'        => (string) ($match['winner_name'] ?? ''),
                'tournament_uuid'    => (string) ($match['tournament_uuid'] ?? ''),
                'tournament_name'    => (string) ($match['tournament_name'] ?? ''),
                'stage_name'         => (string) ($match['stage_name'] ?? ''),
                'group_name'         => (string) ($match['group_name'] ?? ''),
                'venue_name'         => (string) ($match['venue_name'] ?? ''),
                'venue_city'         => (string) ($match['venue_city'] ?? ''),
                'organization_name'  => (string) ($match['organization_name'] ?? ''),
                'team_a_uuid'        => (string) ($match['team_a_uuid'] ?? ''),
                'team_a_name'        => (string) ($match['team_a_name'] ?? ''),
                'team_a_short'       => (string) ($match['team_a_short'] ?? ''),
                'team_a_color'       => (string) ($match['team_a_color'] ?? '#0B1F4D'),
                'team_a_logo'        => self::safePublicMediaPath($match['team_a_logo'] ?? null),
                'team_b_uuid'        => (string) ($match['team_b_uuid'] ?? ''),
                'team_b_name'        => (string) ($match['team_b_name'] ?? ''),
                'team_b_short'       => (string) ($match['team_b_short'] ?? ''),
                'team_b_color'       => (string) ($match['team_b_color'] ?? '#FF7A00'),
                'team_b_logo'        => self::safePublicMediaPath($match['team_b_logo'] ?? null),
            ],
            'innings_briefs'    => $inningsBriefs,
            'live'              => $live,
            'awards'            => $awards,
            'streams'           => $streams,
            'total_ball_events' => $totalBallEvents,
            'poll_interval_ms'  => $pollIntervalMs,
            'updated_at_utc'    => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        if ($includeFullScorecard) {
            $result['innings_cards'] = $inningsCards;
        }

        return self::stripPrivateKeys($result);
    }

    /**
     * Validate and record a public contact inquiry cleanly (zero secret leaks).
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function submitContactInquiry(array $input, string $ipAddress): array
    {
        $name    = trim((string) ($input['name'] ?? ''));
        $email   = trim((string) ($input['email'] ?? ''));
        $subject = trim((string) ($input['subject'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));

        $errors = [];
        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Please enter your name (2–100 characters).';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($subject === '' || mb_strlen($subject) < 3 || mb_strlen($subject) > 120) {
            $errors['subject'] = 'Please enter a brief subject (3–120 characters).';
        }
        if ($message === '' || mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
            $errors['message'] = 'Please enter your message (10–2000 characters).';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        Logger::info('public.contact_inquiry', [
            'name_len'    => mb_strlen($name),
            'email_hash'  => hash('sha256', strtolower($email)),
            'subject'     => $subject,
            'message_len' => mb_strlen($message),
            'ip'          => $ipAddress,
            'ts'          => gmdate('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'message' => 'Thank you! Your inquiry has been received by HK COMPUTERS – RUNIJA.'];
    }

    /**
     * Pure helper: exact required run rate when chasing a target.
     */
    /**
     * RRR is only meaningful during a live chase: a target exists, the match
     * and innings are still in progress, runs are still needed, balls remain
     * and the chasing side is not all out.
     */
    public static function isChaseLive(
        ?string $matchStatus,
        ?string $inningsStatus,
        ?int $targetRuns,
        int $currentRuns,
        int $ballsLeft,
        int $wicketsLost = 0,
        int $maxWickets = 10
    ): bool {
        if ($targetRuns === null || $targetRuns <= 0) {
            return false;
        }
        if (in_array((string) $matchStatus, ['completed', 'tied', 'no_result', 'abandoned', 'postponed', 'scheduled'], true)) {
            return false;
        }
        if ($inningsStatus !== null && $inningsStatus !== '' && $inningsStatus !== 'in_progress') {
            return false;
        }
        return ($targetRuns - $currentRuns) > 0 && $ballsLeft > 0 && $wicketsLost < $maxWickets;
    }

    public static function calculateRequiredRunRate(
        int $targetRuns,
        int $currentRuns,
        int $legalBalls,
        int $maxLegalBalls,
        int $ballsPerOver = 6
    ): ?float {
        if ($targetRuns <= 0) {
            return null;
        }
        $needed = $targetRuns - $currentRuns;
        if ($needed <= 0) {
            return 0.0;
        }
        $remainingBalls = $maxLegalBalls - $legalBalls;
        if ($remainingBalls <= 0) {
            return null;
        }
        $bpo = max(1, $ballsPerOver);
        return round($needed / ($remainingBalls / $bpo), 2);
    }

    /**
     * Pure helper: choose optimal polling cadence (ms) by match status.
     * Terminal states return 0 so clients automatically stop polling.
     */
    public static function resolvePollIntervalMs(string $matchStatus): int
    {
        return match ($matchStatus) {
            'live', 'super_over' => 5000,
            'innings_break', 'toss' => 15000,
            'scheduled' => 30000,
            default => 0,
        };
    }

    /**
     * Pure helper: readable ball-by-ball commentary string when custom text is absent.
     *
     * @param array<string, mixed> $ev
     * @param array<int, array<string, mixed>> $dismissals
     * @param array<int, string> $playerNames
     */
    public static function buildBallCommentary(array $ev, array $dismissals, array $playerNames): string
    {
        $custom = trim((string) ($ev['commentary_text'] ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        $bowler = $playerNames[(int) ($ev['bowler_player_id'] ?? 0)] ?? 'Bowler';
        $striker = $playerNames[(int) ($ev['striker_player_id'] ?? 0)] ?? 'Batter';
        $extraType = (string) ($ev['extra_type'] ?? 'none');
        $rb = (int) ($ev['runs_batter'] ?? 0);
        $re = (int) ($ev['runs_extra'] ?? 0);
        $rp = (int) ($ev['runs_penalty'] ?? 0);

        $prefix = $bowler . ' to ' . $striker . ', ';

        if ($dismissals !== []) {
            $d = $dismissals[0];
            $dType = ucwords(str_replace('_', ' ', (string) ($d['dismissal_type'] ?? 'out')));
            $dName = $playerNames[(int) ($d['dismissed_player_id'] ?? 0)] ?? $striker;
            return $prefix . 'OUT! ' . $dName . ' (' . $dType . ').';
        }

        return match ($extraType) {
            'wide'    => $prefix . ($re > 1 ? $re . ' wides.' : 'wide ball.'),
            'no_ball' => $prefix . 'no ball' . ($rb > 0 ? ', ' . $rb . ' run' . ($rb === 1 ? '' : 's') . ' off the bat.' : '.'),
            'bye'     => $prefix . $re . ' bye' . ($re === 1 ? '' : 's') . '.',
            'leg_bye' => $prefix . $re . ' leg bye' . ($re === 1 ? '' : 's') . '.',
            'penalty' => 'Penalty awarded: ' . $rp . ' runs.',
            default   => match (true) {
                $rb === 6 => $prefix . 'SIX! Maximum over the boundary.',
                $rb === 4 => $prefix . 'FOUR! Finds the boundary rope.',
                $rb === 0 => $prefix . 'no run.',
                $rb === 1 => $prefix . '1 run.',
                default   => $prefix . $rb . ' runs.',
            },
        };
    }

    /**
     * Recursively strip any private organizer/PII keys before public rendering or JSON output.
     */
    public static function stripPrivateKeys(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $clean = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array($k, self::FORBIDDEN_PUBLIC_KEYS, true)) {
                continue;
            }
            $clean[$k] = self::stripPrivateKeys($v);
        }
        return $clean;
    }

    /**
     * Accept only safe web-relative media URLs (never absolute server paths).
     */
    public static function safePublicMediaPath(mixed $path): ?string
    {
        if (!is_string($path)) {
            return null;
        }
        $trimmed = trim($path);
        if ($trimmed === '' || str_contains($trimmed, '..') || str_starts_with($trimmed, 'javascript:')) {
            return null;
        }
        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }
        return null;
    }

    public static function isValidUuid(string $uuid): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid);
    }

    /**
     * @param array<int, array<string, mixed>> $matches
     * @return array<int, array<string, mixed>>
     */
    private function attachInningsScores(array $matches): array
    {
        if ($matches === []) {
            return [];
        }
        $ids = array_map(static fn (array $m): int => (int) ($m['id'] ?? 0), $matches);
        $inningsMap = $this->repo->listInningsSummariesForMatchIds($ids);

        $out = [];
        foreach ($matches as $m) {
            $mId = (int) ($m['id'] ?? 0);
            $bpo = max(1, (int) ($m['balls_per_over'] ?? 6));
            $inns = [];
            foreach ($inningsMap[$mId] ?? [] as $row) {
                $inns[] = [
                    'innings_number'  => (int) $row['innings_number'],
                    'is_super_over'   => (int) $row['is_super_over'],
                    'batting_team_id' => (int) $row['batting_team_id'],
                    'total_runs'      => (int) $row['total_runs'],
                    'wickets_lost'    => (int) $row['wickets_lost'],
                    'overs_text'      => StrikeAndOverCalculator::formatOvers((int) $row['legal_balls'], $bpo),
                    'target_runs'     => $row['target_runs'] !== null ? (int) $row['target_runs'] : null,
                ];
            }
            $m['innings_scores'] = $inns;
            $m['team_a_logo'] = self::safePublicMediaPath($m['team_a_logo'] ?? null);
            $m['team_b_logo'] = self::safePublicMediaPath($m['team_b_logo'] ?? null);
            unset($m['id']);
            $out[] = self::stripPrivateKeys($m);
        }
        return $out;
    }

    /**
     * Extract safe public subset from `tournaments.rules_json` (never raw secrets).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateTournaments(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $rules = [];
            if (!empty($r['rules_json']) && is_string($r['rules_json'])) {
                $decoded = json_decode($r['rules_json'], true);
                if (is_array($decoded)) {
                    $rules = $decoded;
                }
            }
            $r['logo_path'] = self::safePublicMediaPath($rules['logo_path'] ?? null);
            $r['banner_path'] = self::safePublicMediaPath($r['banner_path'] ?? null);
            $r['organization_logo'] = self::safePublicMediaPath($r['organization_logo'] ?? null);
            $r['prize_summary'] = isset($rules['prize_summary']) ? (string) $rules['prize_summary'] : '';
            $r['entry_fee'] = isset($rules['entry_fee']) ? (float) $rules['entry_fee'] : 0.0;
            $r['rules_text'] = isset($rules['custom_rules']) ? (string) $rules['custom_rules'] : '';
            unset($r['rules_json'], $r['id'], $r['organization_id']);
            $out[] = self::stripPrivateKeys($r);
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $tournament
     * @param array<int, array<string, mixed>> $teams
     * @param array<int, array<string, mixed>> $matches
     * @param array<int, array<string, mixed>> $innings
     * @return array<int, array<string, mixed>>
     */
    private function computeStandings(array $tournament, array $teams, array $matches, array $innings): array
    {
        $inningsByMatch = [];
        foreach ($innings as $inn) {
            if (!empty($inn['is_super_over'])) {
                continue;
            }
            $inningsByMatch[(int) $inn['match_id']][] = [
                'batting_team_id' => (int) $inn['batting_team_id'],
                'bowling_team_id' => (int) $inn['bowling_team_id'],
                'total_runs'      => (int) $inn['state_runs'],
                'legal_balls'     => (int) $inn['state_legal_balls'],
                'wickets_lost'    => (int) $inn['state_wickets'],
                'max_legal_balls' => (int) $inn['max_legal_balls'],
                'wickets_cap'     => 10,
            ];
        }

        $payloadMatches = [];
        foreach ($matches as $m) {
            $mId = (int) $m['id'];
            $stageType = (string) ($m['stage_type'] ?? '');
            $payloadMatches[] = [
                'team_a_id'           => (int) $m['team_a_id'],
                'team_b_id'           => (int) $m['team_b_id'],
                'status'              => (string) $m['status'],
                'winner_team_id'      => $m['winner_team_id'] !== null ? (int) $m['winner_team_id'] : null,
                'group_id'            => $m['group_id'] !== null ? (int) $m['group_id'] : null,
                'exclude_from_points' => in_array($stageType, ['knockout', 'playoff'], true),
                'regular_innings'     => $inningsByMatch[$mId] ?? [],
            ];
        }

        $qualByGroup = [];
        foreach ($teams as $t) {
            $gKey = (string) ((int) ($t['group_id'] ?? 0));
            if (!empty($t['advancing_teams_count'])) {
                $qualByGroup[$gKey] = (int) $t['advancing_teams_count'];
            }
        }

        return PointsAndNrrCalculator::calculateStandings($tournament, $teams, $payloadMatches, $qualByGroup);
    }
}
