<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\ScoringRepository;
use App\Services\Scoring\DeliveryValidator;
use App\Services\Scoring\MatchResultCalculator;
use App\Services\Scoring\RunAndExtraCalculator;
use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Scoring\WicketValidator;
use PDO;

/**
 * Dedicated Transactional Live Cricket Scoring Engine.
 *
 * Guarantees:
 * - Every mutation executes inside a MySQL transaction with `FOR UPDATE` row locking.
 * - Exclusive single-controller lock (`innings_state.controller_user_id`).
 * - Optimistic concurrency check (`expected_state_version`).
 * - Idempotent ball submissions (`idempotency_key` unique per org).
 * - Non-destructive undo/edit history (`is_reversed = 1` + `scoring_revisions`).
 * - Integer legal balls only (zero decimal overs).
 * - Full scorecard & `player_match_statistics` reconstruction from `ball_events`.
 */
final class ScoringEngine
{
    private ScoringRepository $repo;

    public function __construct(?ScoringRepository $repo = null)
    {
        $this->repo = $repo ?? new ScoringRepository();
    }

    public function repository(): ScoringRepository
    {
        return $this->repo;
    }

    /**
     * Build complete live scorer state payload for UI/API (safe read-only).
     *
     * @return array<string, mixed>|null
     */
    public function getLiveMatchState(int $organizationId, string $matchUuid, ?string $preferredInningsUuid = null): ?array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) {
            return null;
        }
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) $match['balls_per_over']);

        $inningsList = $this->repo->listInnings($organizationId, $matchId);
        $activeInnings = null;

        if ($preferredInningsUuid !== null && $preferredInningsUuid !== '') {
            foreach ($inningsList as $inn) {
                if ((string) $inn['uuid'] === $preferredInningsUuid) {
                    $activeInnings = $inn;
                    break;
                }
            }
        }
        if ($activeInnings === null) {
            foreach ($inningsList as $inn) {
                if ((string) $inn['status'] === 'in_progress') {
                    $activeInnings = $inn;
                    break;
                }
            }
        }
        if ($activeInnings === null) {
            // Nothing live: open the next innings waiting to start (e.g. 2nd innings after a break).
            foreach ($inningsList as $inn) {
                if ((string) $inn['status'] === 'pending') {
                    $activeInnings = $inn;
                    break;
                }
            }
        }
        if ($activeInnings === null && $inningsList !== []) {
            $activeInnings = $inningsList[count($inningsList) - 1];
        }

        $pdo = Database::connection();
        $rebuilt = null;
        $stateRow = null;
        $revisions = [];
        $battingPool = [];
        $bowlingPool = [];

        if ($activeInnings !== null) {
            $innId = (int) $activeInnings['id'];
            $stateRow = $this->repo->findInningsState($organizationId, $innId);
            $events = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $dismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);

            $battingPool = $this->repo->listTeamPlayersForScoring($organizationId, $tournId, $matchId, (int) $activeInnings['batting_team_id']);
            $bowlingPool = $this->repo->listTeamPlayersForScoring($organizationId, $tournId, $matchId, (int) $activeInnings['bowling_team_id']);

            $allIds = [];
            foreach (array_merge($battingPool, $bowlingPool) as $p) {
                $allIds[] = (int) $p['player_id'];
            }
            if ($stateRow) {
                $allIds[] = (int) ($stateRow['striker_player_id'] ?? 0);
                $allIds[] = (int) ($stateRow['non_striker_player_id'] ?? 0);
                $allIds[] = (int) ($stateRow['current_bowler_player_id'] ?? 0);
            }
            $nameMap = $this->repo->getPlayerNameMap($pdo, $organizationId, $allIds);

            $rebuilt = ScorecardRebuilder::rebuild(
                $events,
                $dismissals,
                $bpo,
                $nameMap,
                isset($stateRow['striker_player_id']) ? (int) $stateRow['striker_player_id'] : null,
                isset($stateRow['non_striker_player_id']) ? (int) $stateRow['non_striker_player_id'] : null,
                isset($stateRow['current_bowler_player_id']) ? (int) $stateRow['current_bowler_player_id'] : null
            );

            // Preserve manually selected striker/non-striker/bowler stored in innings_state
            if ($stateRow) {
                if (!empty($stateRow['striker_player_id'])) {
                    $rebuilt['state']['striker_player_id'] = (int) $stateRow['striker_player_id'];
                }
                if (!empty($stateRow['non_striker_player_id'])) {
                    $rebuilt['state']['non_striker_player_id'] = (int) $stateRow['non_striker_player_id'];
                }
                if (!empty($stateRow['current_bowler_player_id'])) {
                    $rebuilt['state']['current_bowler_player_id'] = (int) $stateRow['current_bowler_player_id'];
                }
                $rebuilt['state']['state_version'] = (int) $stateRow['state_version'];
                $rebuilt['state']['controller_user_id'] = $stateRow['controller_user_id'] !== null ? (int) $stateRow['controller_user_id'] : null;
                $rebuilt['state']['controller_name'] = (string) ($stateRow['controller_name'] ?? '');
                $rebuilt['state']['wickets_cap'] = (int) ($stateRow['wickets_cap'] ?? 10);
            }
            $revisions = $this->repo->listRevisions($organizationId, $innId, 20);
        }

        return [
            'match'          => $match,
            'innings_list'   => $inningsList,
            'active_innings' => $activeInnings,
            'innings_state'  => $stateRow,
            'scorecard'      => $rebuilt,
            'revisions'      => $revisions,
            'batting_pool'   => $battingPool,
            'bowling_pool'   => $bowlingPool,
        ];
    }

    /**
     * Start an innings (creates/locks `innings_state`, sets match `live`, acquires controller lock).
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, innings_uuid?: string, state_version?: int}
     */
    public function startInnings(int $organizationId, string $matchUuid, array $input, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];

        $inningsUuid = trim((string) ($input['innings_uuid'] ?? ''));
        $innings = $inningsUuid !== '' ? $this->repo->findInningsByUuid($organizationId, $matchId, $inningsUuid) : null;
        if (!$innings) {
            // Fall back to first pending innings
            foreach ($this->repo->listInnings($organizationId, $matchId) as $row) {
                if ((string) $row['status'] === 'pending') {
                    $innings = $row;
                    break;
                }
            }
        }
        if (!$innings) {
            return ['ok' => false, 'message' => 'No pending innings found. Save toss setup first.', 'status_code' => 422];
        }

        $strikerId = (int) ($input['striker_player_id'] ?? 0);
        $nonStrikerId = (int) ($input['non_striker_player_id'] ?? 0);
        $bowlerId = (int) ($input['bowler_player_id'] ?? 0);

        if ($strikerId <= 0 || $nonStrikerId <= 0 || $bowlerId <= 0 || $strikerId === $nonStrikerId) {
            return ['ok' => false, 'message' => 'Select distinct striker, non-striker, and opening bowler.', 'status_code' => 422];
        }

        $innId = (int) $innings['id'];
        $isSuperOver = !empty($innings['is_super_over']);
        $wicketsCap = $isSuperOver ? 2 : 10;
        if (!$isSuperOver) {
            // Short-handed sides (fewer than 11 in the Playing XI) are all out when one batter is left.
            $battingPool = $this->repo->listTeamPlayersForScoring($organizationId, $tournId, $matchId, (int) $innings['batting_team_id']);
            $poolSize = count($battingPool);
            if ($poolSize >= 2 && $poolSize < 11) {
                $wicketsCap = $poolSize - 1;
            }
        }

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $now = utc_now();
            $existingState = $this->repo->lockInningsState($pdo, $organizationId, $innId);

            if (!$existingState) {
                $pdo->prepare(
                    'INSERT INTO innings_state (
                        innings_id, organization_id, match_id, state_version, last_event_seq,
                        wickets_cap, striker_player_id, non_striker_player_id, current_bowler_player_id,
                        controller_user_id, controller_locked_at_utc
                    ) VALUES (
                        :inn_id, :org_id, :match_id, 1, 0,
                        :wcap, :striker, :non_striker, :bowler,
                        :ctrl, :now
                    )'
                )->execute([
                    ':inn_id'      => $innId,
                    ':org_id'      => $organizationId,
                    ':match_id'    => $matchId,
                    ':wcap'        => $wicketsCap,
                    ':striker'     => $strikerId,
                    ':non_striker' => $nonStrikerId,
                    ':bowler'      => $bowlerId,
                    ':ctrl'        => $actorUserId,
                    ':now'         => $now,
                ]);
                $newVersion = 1;
            } else {
                $newVersion = (int) $existingState['state_version'] + 1;
                $pdo->prepare(
                    'UPDATE innings_state
                     SET state_version = :ver, striker_player_id = :striker,
                         non_striker_player_id = :non_striker, current_bowler_player_id = :bowler,
                         controller_user_id = :ctrl, controller_locked_at_utc = :now
                     WHERE organization_id = :org_id AND innings_id = :inn_id'
                )->execute([
                    ':ver'         => $newVersion,
                    ':striker'     => $strikerId,
                    ':non_striker' => $nonStrikerId,
                    ':bowler'      => $bowlerId,
                    ':ctrl'        => $actorUserId,
                    ':now'         => $now,
                    ':org_id'      => $organizationId,
                    ':inn_id'      => $innId,
                ]);
            }

            $pdo->prepare(
                'UPDATE match_innings SET status = \'in_progress\', started_at_utc = COALESCE(started_at_utc, :now)
                 WHERE organization_id = :org_id AND id = :id'
            )->execute([':now' => $now, ':org_id' => $organizationId, ':id' => $innId]);

            $pdo->prepare(
                'UPDATE matches SET status = :st, started_at_utc = COALESCE(started_at_utc, :now)
                 WHERE organization_id = :org_id AND id = :id'
            )->execute([
                ':st'     => $isSuperOver ? 'super_over' : 'live',
                ':now'    => $now,
                ':org_id' => $organizationId,
                ':id'     => $matchId,
            ]);

            $this->repo->appendOutbox($pdo, $organizationId, $matchId, $innId, null, 'innings.started', [
                'innings_number' => (int) $innings['innings_number'],
                'is_super_over'  => $isSuperOver,
            ]);

            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            Logger::error('Failed starting innings', ['match_uuid' => $matchUuid, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not start innings.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'scoring.innings_started', 'match_innings', $innId, [
            'match_id' => $matchId, 'tournament_id' => $tournId,
        ]);

        return [
            'ok'            => true,
            'message'       => 'Innings started and live controller lock acquired.',
            'status_code'   => 200,
            'innings_uuid'  => (string) $innings['uuid'],
            'state_version' => $newVersion,
        ];
    }

    /**
     * Take over exclusive scoring controller lock (authorized primary scorer / admin).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function takeOverControl(int $organizationId, string $matchUuid, string $inningsUuid, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $innings = $this->repo->findInningsByUuid($organizationId, (int) $match['id'], $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];

        $innId = (int) $innings['id'];
        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            if (!$state) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Innings has not started yet.', 'status_code' => 422];
            }
            $prevCtrl = $state['controller_user_id'];
            $pdo->prepare(
                'UPDATE innings_state
                 SET controller_user_id = :ctrl, controller_locked_at_utc = :now, state_version = state_version + 1
                 WHERE organization_id = :org_id AND innings_id = :inn_id'
            )->execute([':ctrl' => $actorUserId, ':now' => utc_now(), ':org_id' => $organizationId, ':inn_id' => $innId]);
            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            return ['ok' => false, 'message' => 'Could not acquire controller lock.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'scoring.controller_takeover', 'match_innings', $innId, [
            'previous_controller_user_id' => $prevCtrl,
            'new_controller_user_id'      => $actorUserId,
        ]);

        return ['ok' => true, 'message' => 'Scoring control transferred to your account.', 'status_code' => 200];
    }

    /**
     * Record a ball-by-ball delivery transactionally with locking, idempotency, and rebuild.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, idempotent_replay?: bool, event_uuid?: string, state_version?: int, innings_ended?: bool, scorecard?: array<string, mixed>}
     */
    public function recordBall(int $organizationId, string $matchUuid, string $inningsUuid, array $input, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) $match['balls_per_over']);

        $innings = $this->repo->findInningsByUuid($organizationId, $matchId, $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];
        if ((string) $innings['status'] !== 'in_progress') {
            return ['ok' => false, 'message' => 'This innings is not currently in progress.', 'status_code' => 422];
        }
        $innId = (int) $innings['id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            // 1. Row-level lock on innings_state
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            if (!$state) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Innings state is not initialized. Start innings first.', 'status_code' => 422];
            }

            // 2. Idempotency check BEFORE concurrency version rejection
            $idemKey = trim((string) ($input['idempotency_key'] ?? ''));
            if ($idemKey !== '') {
                $dup = $this->repo->findEventByIdempotencyKey($pdo, $organizationId, $idemKey);
                if ($dup) {
                    $this->txCommit($pdo);
                    return [
                        'ok'                => true,
                        'message'           => 'Duplicate request ignored safely (idempotent replay).',
                        'status_code'       => 200,
                        'idempotent_replay' => true,
                        'event_uuid'        => (string) $dup['uuid'],
                        'state_version'     => (int) $state['state_version'],
                    ];
                }
            }

            // 3. Exclusive single-controller check
            $ctrlId = $state['controller_user_id'] !== null ? (int) $state['controller_user_id'] : null;
            if ($ctrlId !== null && $ctrlId !== $actorUserId) {
                $this->txRollback($pdo);
                return [
                    'ok'          => false,
                    'message'     => 'Another scorer (' . ($state['controller_name'] ?: 'User #' . $ctrlId) . ') currently controls this innings. Take over control first.',
                    'status_code' => 409,
                ];
            }

            // 4. Optimistic concurrency check
            if (isset($input['expected_state_version']) && is_numeric($input['expected_state_version'])) {
                $expectedVer = (int) $input['expected_state_version'];
                if ($expectedVer !== (int) $state['state_version']) {
                    $this->txRollback($pdo);
                    return [
                        'ok'            => false,
                        'message'       => 'Scoring state changed concurrently. Refresh and retry.',
                        'status_code'   => 409,
                        'state_version' => (int) $state['state_version'],
                    ];
                }
            }

            // 5. Reconstruct current prior context from ball_events to check previous-over bowler
            $priorEvents = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $priorDismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);
            $priorRebuilt = ScorecardRebuilder::rebuild($priorEvents, $priorDismissals, $bpo);
            $prevOverBowlerId = $priorRebuilt['state']['previous_over_bowler_id'];
            $atStartOfNewOver = (bool) $priorRebuilt['state']['at_start_of_new_over'];

            $strikerId = !empty($input['striker_player_id']) ? (int) $input['striker_player_id'] : (int) ($state['striker_player_id'] ?? 0);
            $nonStrikerId = !empty($input['non_striker_player_id']) ? (int) $input['non_striker_player_id'] : (int) ($state['non_striker_player_id'] ?? 0);
            $bowlerId = !empty($input['bowler_player_id']) ? (int) $input['bowler_player_id'] : (int) ($state['current_bowler_player_id'] ?? 0);

            // 6. Validate delivery input
            $delivCheck = DeliveryValidator::validate($input, $strikerId, $nonStrikerId, $bowlerId, $prevOverBowlerId, $atStartOfNewOver);
            if (!$delivCheck['ok']) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => (string) $delivCheck['error'], 'status_code' => 422];
            }
            $dn = $delivCheck['normalized'];

            // 7. Compute runs, extras, legality, and free hit
            $isCurrentFreeHit = !empty($state['free_hit_pending']);
            $calc = RunAndExtraCalculator::calculate(
                $dn['extra_type'],
                $dn['runs_batter'],
                $dn['runs_extra'],
                $dn['runs_penalty'],
                $dn['is_boundary'],
                $isCurrentFreeHit,
                [
                    'wide_runs'           => (int) $match['wide_runs'],
                    'no_ball_runs'        => (int) $match['no_ball_runs'],
                    'free_hit_on_no_ball' => (int) $match['free_hit_on_no_ball'],
                ]
            );

            // 8. Validate optional wicket/dismissal (accepts canonical nested `wicket` or flat legacy fields)
            $wicketNorm = null;
            $wicketInput = (!empty($input['wicket']) && is_array($input['wicket']))
                ? $input['wicket']
                : (!empty($input['dismissal_type']) ? [
                    'dismissal_type'              => (string) $input['dismissal_type'],
                    'dismissed_player_id'         => (int) ($input['dismissed_player_id'] ?? $strikerId),
                    'fielder_player_id'           => !empty($input['fielder_player_id']) ? (int) $input['fielder_player_id'] : null,
                    'assistant_fielder_player_id' => !empty($input['assistant_fielder_player_id']) ? (int) $input['assistant_fielder_player_id'] : null,
                ] : []);
            $hasWicket = $wicketInput !== [] && !empty($wicketInput['dismissal_type']);
            if ($hasWicket) {
                $wCheck = WicketValidator::validate($wicketInput, $calc['extra_type'], $isCurrentFreeHit, $strikerId, $nonStrikerId, $bowlerId);
                if (!$wCheck['ok']) {
                    $this->txRollback($pdo);
                    return ['ok' => false, 'message' => (string) $wCheck['error'], 'status_code' => 422];
                }
                $wicketNorm = $wCheck['normalized'];
            }

            // 9. Compute integer coordinates & insert source-of-truth ball_events row
            $coords = StrikeAndOverCalculator::computeBallCoordinates((int) $state['legal_balls'], $calc['is_legal_delivery'], $bpo);
            $nextSeq = $this->nextEventSeq($pdo, $organizationId, $innId);
            $eventUuid = self::generateUuid();

            $insEv = $pdo->prepare(
                'INSERT INTO ball_events (
                    uuid, organization_id, match_id, innings_id, event_seq, idempotency_key,
                    legal_ball_number, over_number, ball_in_over,
                    striker_player_id, non_striker_player_id, bowler_player_id,
                    is_legal_delivery, is_free_hit, runs_batter, runs_extra, runs_penalty,
                    total_runs, extra_type, is_boundary_four, is_boundary_six,
                    commentary_text, is_reversed, recorded_by_user_id
                ) VALUES (
                    :uuid, :org_id, :match_id, :inn_id, :seq, :ikey,
                    :legal_no, :over_no, :ball_in_over,
                    :striker, :non_striker, :bowler,
                    :is_legal, :is_fh, :rb, :re, :rp,
                    :total, :etype, :is_4, :is_6,
                    :comm, 0, :recorder
                )'
            );
            $insEv->execute([
                ':uuid'         => $eventUuid,
                ':org_id'       => $organizationId,
                ':match_id'     => $matchId,
                ':inn_id'       => $innId,
                ':seq'          => $nextSeq,
                ':ikey'         => $dn['idempotency_key'],
                ':legal_no'     => $coords['legal_ball_number'],
                ':over_no'      => $coords['over_number'],
                ':ball_in_over' => $coords['ball_in_over'],
                ':striker'      => $strikerId,
                ':non_striker'  => $nonStrikerId,
                ':bowler'       => $bowlerId,
                ':is_legal'     => $calc['is_legal_delivery'],
                ':is_fh'        => $calc['is_free_hit_ball'],
                ':rb'           => $calc['runs_batter'],
                ':re'           => $calc['runs_extra'],
                ':rp'           => $calc['runs_penalty'],
                ':total'        => $calc['total_runs'],
                ':etype'        => $calc['extra_type'],
                ':is_4'         => $calc['is_boundary_four'],
                ':is_6'         => $calc['is_boundary_six'],
                ':comm'         => $dn['commentary_text'],
                ':recorder'     => $actorUserId,
            ]);
            $ballEventId = (int) $pdo->lastInsertId();

            // 10. Insert dismissal record if wicket occurred
            $incomingBatterId = !empty($input['incoming_batter_player_id']) ? (int) $input['incoming_batter_player_id'] : null;
            if ($wicketNorm !== null) {
                $pdo->prepare(
                    'INSERT INTO ball_dismissals (
                        uuid, organization_id, match_id, innings_id, ball_event_id,
                        dismissed_player_id, dismissal_type, bowler_credited,
                        bowler_player_id, fielder_player_id, assistant_fielder_player_id, notes
                    ) VALUES (
                        :uuid, :org_id, :match_id, :inn_id, :ev_id,
                        :dismissed, :dtype, :bcred,
                        :bowler, :fielder, :asst, :notes
                    )'
                )->execute([
                    ':uuid'      => self::generateUuid(),
                    ':org_id'    => $organizationId,
                    ':match_id'  => $matchId,
                    ':inn_id'    => $innId,
                    ':ev_id'     => $ballEventId,
                    ':dismissed' => $wicketNorm['dismissed_player_id'],
                    ':dtype'     => $wicketNorm['dismissal_type'],
                    ':bcred'     => $wicketNorm['bowler_credited'],
                    ':bowler'    => $wicketNorm['bowler_player_id'],
                    ':fielder'   => $wicketNorm['fielder_player_id'],
                    ':asst'      => $wicketNorm['assistant_fielder_player_id'],
                    ':notes'     => $wicketNorm['notes'],
                ]);
            }

            // 11. Deterministically rebuild entire innings state & player stats
            $allEvents = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $allDismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);
            $rebuilt = ScorecardRebuilder::rebuild($allEvents, $allDismissals, $bpo);
            $st = $rebuilt['state'];

            // Apply explicit incoming batter / crossed-on-wicket override
            $rotated = StrikeAndOverCalculator::rotateStrike(
                $strikerId,
                $nonStrikerId,
                $calc['runs_for_strike_swap'],
                $coords['over_completed'],
                $wicketNorm ? (int) $wicketNorm['dismissed_player_id'] : null,
                $incomingBatterId,
                (bool) $dn['crossed_on_wicket']
            );
            $nextStrikerId = $rotated['striker_id'];
            $nextNonStrikerId = $rotated['non_striker_id'];
            $nextVersion = (int) $state['state_version'] + 1;

            $pdo->prepare(
                'UPDATE innings_state
                 SET state_version = :ver, last_event_seq = :seq,
                     total_runs = :runs, wickets_lost = :wkts, legal_balls = :lb,
                     extras_total = :extras, wides = :wides, no_balls = :nbs,
                     byes = :byes, leg_byes = :lbs, penalties = :pen,
                     fours = :fours, sixes = :sixes,
                     striker_player_id = :striker, non_striker_player_id = :non_striker,
                     current_bowler_player_id = :bowler, free_hit_pending = :fh,
                     controller_user_id = :ctrl, controller_locked_at_utc = :now
                 WHERE organization_id = :org_id AND innings_id = :inn_id'
            )->execute([
                ':ver'         => $nextVersion,
                ':seq'         => $nextSeq,
                ':runs'        => $st['total_runs'],
                ':wkts'        => $st['wickets_lost'],
                ':lb'          => $st['legal_balls'],
                ':extras'      => $st['extras_total'],
                ':wides'       => $st['wides'],
                ':nbs'         => $st['no_balls'],
                ':byes'        => $st['byes'],
                ':lbs'         => $st['leg_byes'],
                ':pen'         => $st['penalties'],
                ':fours'       => $st['fours'],
                ':sixes'       => $st['sixes'],
                ':striker'     => $nextStrikerId,
                ':non_striker' => $nextNonStrikerId,
                ':bowler'      => $bowlerId,
                ':fh'          => $calc['free_hit_next'],
                ':ctrl'        => $actorUserId,
                ':now'         => utc_now(),
                ':org_id'      => $organizationId,
                ':inn_id'      => $innId,
            ]);

            $this->repo->syncPlayerMatchStats(
                $pdo,
                $organizationId,
                $tournId,
                $matchId,
                $innId,
                (int) $innings['batting_team_id'],
                (int) $innings['bowling_team_id'],
                $rebuilt
            );

            // 12. Check automatic innings / match completion
            $wicketsCap = (int) ($state['wickets_cap'] ?? 10);
            $targetRuns = $innings['target_runs'] !== null ? (int) $innings['target_runs'] : null;
            $inningsEnded = MatchResultCalculator::shouldEndInnings(
                (int) $st['total_runs'],
                (int) $st['wickets_lost'],
                (int) $st['legal_balls'],
                (int) $innings['max_legal_balls'],
                $wicketsCap,
                $targetRuns
            );

            if ($inningsEnded) {
                $this->finalizeInningsAndMaybeMatch($pdo, $organizationId, $match, $innings, (int) $st['total_runs'], (int) $st['wickets_lost'], $wicketsCap);
            }

            $this->repo->appendOutbox($pdo, $organizationId, $matchId, $innId, $ballEventId, 'ball.recorded', [
                'event_uuid'    => $eventUuid,
                'total_runs'    => $st['total_runs'],
                'wickets_lost'  => $st['wickets_lost'],
                'legal_balls'   => $st['legal_balls'],
                'overs_text'    => $st['overs_text'],
                'state_version' => $nextVersion,
                'innings_ended' => $inningsEnded,
            ]);

            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            Logger::error('Ball recording transaction rolled back', ['match_uuid' => $matchUuid, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Failed recording delivery. Transaction rolled back safely.', 'status_code' => 500];
        }

        return [
            'ok'            => true,
            'message'       => $inningsEnded ? 'Ball recorded — Innings complete!' : 'Ball recorded.',
            'status_code'   => 201,
            'event_uuid'    => $eventUuid,
            'state_version' => $nextVersion,
            'innings_ended' => $inningsEnded,
            'scorecard'     => $rebuilt,
        ];
    }

    /**
     * Non-destructive Undo Last Ball (marks is_reversed = 1, logs scoring_revisions, rebuilds state).
     *
     * @return array{ok: bool, message: string, status_code: int, state_version?: int}
     */
    public function undoLastBall(int $organizationId, string $matchUuid, string $inningsUuid, string $reason, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) $match['balls_per_over']);

        $innings = $this->repo->findInningsByUuid($organizationId, $matchId, $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];
        $innId = (int) $innings['id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            if (!$state) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Innings has no recorded state.', 'status_code' => 422];
            }

            $latest = $this->repo->findLatestActiveEvent($pdo, $organizationId, $innId);
            if (!$latest) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'No active deliveries to undo.', 'status_code' => 422];
            }

            $prevSnapshot = $this->snapshotState($state);
            $pdo->prepare('UPDATE ball_events SET is_reversed = 1 WHERE organization_id = :org_id AND id = :id')
                ->execute([':org_id' => $organizationId, ':id' => (int) $latest['id']]);

            $events = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $dismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);
            $rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, $bpo);
            $st = $rebuilt['state'];
            $nextVer = (int) $state['state_version'] + 1;

            $this->persistRebuiltState($pdo, $organizationId, $innId, $st, $nextVer, $actorUserId);
            $this->repo->syncPlayerMatchStats($pdo, $organizationId, $tournId, $matchId, $innId, (int) $innings['batting_team_id'], (int) $innings['bowling_team_id'], $rebuilt);

            // Restore in_progress if innings had just auto-completed
            if ((string) $innings['status'] === 'completed') {
                $pdo->prepare('UPDATE match_innings SET status = \'in_progress\', completed_at_utc = NULL WHERE organization_id = :org_id AND id = :id')
                    ->execute([':org_id' => $organizationId, ':id' => $innId]);
                $pdo->prepare('UPDATE matches SET status = :st WHERE organization_id = :org_id AND id = :id')
                    ->execute([':st' => !empty($innings['is_super_over']) ? 'super_over' : 'live', ':org_id' => $organizationId, ':id' => $matchId]);
            }

            $pdo->prepare(
                'INSERT INTO scoring_revisions (
                    uuid, organization_id, match_id, innings_id, original_ball_event_id,
                    revision_type, reason, previous_snapshot_json, new_snapshot_json, revised_by_user_id
                ) VALUES (
                    :uuid, :org_id, :match_id, :inn_id, :orig_id,
                    \'undo\', :reason, :prev_json, :new_json, :user_id
                )'
            )->execute([
                ':uuid'      => self::generateUuid(),
                ':org_id'    => $organizationId,
                ':match_id'  => $matchId,
                ':inn_id'    => $innId,
                ':orig_id'   => (int) $latest['id'],
                ':reason'    => mb_substr(trim($reason) !== '' ? trim($reason) : 'Undo last ball', 0, 255),
                ':prev_json' => json_encode($prevSnapshot, JSON_UNESCAPED_UNICODE) ?: '{}',
                ':new_json'  => json_encode($st, JSON_UNESCAPED_UNICODE) ?: '{}',
                ':user_id'   => $actorUserId,
            ]);

            $this->repo->appendOutbox($pdo, $organizationId, $matchId, $innId, (int) $latest['id'], 'ball.undone', ['state_version' => $nextVer]);
            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            Logger::error('Undo last ball failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not undo last ball.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'scoring.ball_undone', 'match_innings', $innId, ['reason' => $reason]);
        return ['ok' => true, 'message' => 'Last ball undone and scorecard rebuilt.', 'status_code' => 200, 'state_version' => $nextVer];
    }

    /**
     * Update current striker, non-striker, or bowler manually (e.g. retired hurt return or new over).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function updateActivePlayers(
        int $organizationId,
        string $matchUuid,
        string $inningsUuid,
        ?int $strikerId,
        ?int $nonStrikerId,
        ?int $bowlerId,
        int $actorUserId
    ): array {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $innings = $this->repo->findInningsByUuid($organizationId, (int) $match['id'], $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];
        $innId = (int) $innings['id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            if (!$state) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Start innings first.', 'status_code' => 422];
            }
            $s = ($strikerId !== null && $strikerId > 0) ? $strikerId : (int) ($state['striker_player_id'] ?? 0);
            $ns = ($nonStrikerId !== null && $nonStrikerId > 0) ? $nonStrikerId : (int) ($state['non_striker_player_id'] ?? 0);
            $bw = ($bowlerId !== null && $bowlerId > 0) ? $bowlerId : (int) ($state['current_bowler_player_id'] ?? 0);

            if ($s > 0 && $ns > 0 && $s === $ns) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Striker and non-striker must be different players.', 'status_code' => 422];
            }

            // Consecutive-over bowler check when changing bowler at start of new over
            if ($bowlerId !== null && $bowlerId > 0) {
                $events = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
                $dismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);
                $rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, max(1, (int) $match['balls_per_over']));
                if ($rebuilt['state']['at_start_of_new_over'] && $rebuilt['state']['previous_over_bowler_id'] === $bw) {
                    $this->txRollback($pdo);
                    return ['ok' => false, 'message' => 'The same bowler cannot bowl two consecutive overs.', 'status_code' => 422];
                }
            }

            $pdo->prepare(
                'UPDATE innings_state
                 SET striker_player_id = :s, non_striker_player_id = :ns, current_bowler_player_id = :bw,
                     state_version = state_version + 1
                 WHERE organization_id = :org_id AND innings_id = :inn_id'
            )->execute([
                ':s'      => $s > 0 ? $s : null,
                ':ns'     => $ns > 0 ? $ns : null,
                ':bw'     => $bw > 0 ? $bw : null,
                ':org_id' => $organizationId,
                ':inn_id' => $innId,
            ]);
            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            return ['ok' => false, 'message' => 'Could not update active players.', 'status_code' => 500];
        }

        return ['ok' => true, 'message' => 'Active batter/bowler updated.', 'status_code' => 200];
    }

    /**
     * End current innings manually and transition match cleanly.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function endInnings(int $organizationId, string $matchUuid, string $inningsUuid, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $innings = $this->repo->findInningsByUuid($organizationId, (int) $match['id'], $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];
        $innId = (int) $innings['id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            $runs = $state ? (int) $state['total_runs'] : 0;
            $wkts = $state ? (int) $state['wickets_lost'] : 0;
            $wcap = $state ? (int) ($state['wickets_cap'] ?? 10) : 10;

            $this->finalizeInningsAndMaybeMatch($pdo, $organizationId, $match, $innings, $runs, $wkts, $wcap);
            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            return ['ok' => false, 'message' => 'Could not end innings.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'scoring.innings_ended', 'match_innings', $innId, []);
        return ['ok' => true, 'message' => 'Innings completed.', 'status_code' => 200];
    }

    /**
     * Create a pair of Super Over innings (innings #3 and #4) when a match is tied.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function startSuperOver(int $organizationId, string $matchUuid, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) $match['balls_per_over']);

        $existing = $this->repo->listInnings($organizationId, $matchId);
        $maxNum = 0;
        $secondInn = null;
        foreach ($existing as $r) {
            if ((int) $r['innings_number'] > $maxNum) $maxNum = (int) $r['innings_number'];
            if ((int) $r['innings_number'] === 2) $secondInn = $r;
        }
        $team1 = $secondInn ? (int) $secondInn['batting_team_id'] : (int) $match['team_a_id']; // Team batting 2nd bats first in Super Over
        $team2 = $team1 === (int) $match['team_a_id'] ? (int) $match['team_b_id'] : (int) $match['team_a_id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $ins = $pdo->prepare(
                'INSERT INTO match_innings (uuid, organization_id, tournament_id, match_id, innings_number, is_super_over, batting_team_id, bowling_team_id, max_legal_balls, status)
                 VALUES (:uuid, :org_id, :tourn_id, :match_id, :num, 1, :bat, :bowl, :max_balls, \'pending\')'
            );
            $ins->execute([':uuid' => self::generateUuid(), ':org_id' => $organizationId, ':tourn_id' => $tournId, ':match_id' => $matchId, ':num' => $maxNum + 1, ':bat' => $team1, ':bowl' => $team2, ':max_balls' => $bpo]);
            $ins->execute([':uuid' => self::generateUuid(), ':org_id' => $organizationId, ':tourn_id' => $tournId, ':match_id' => $matchId, ':num' => $maxNum + 2, ':bat' => $team2, ':bowl' => $team1, ':max_balls' => $bpo]);

            $pdo->prepare('UPDATE matches SET status = \'super_over\' WHERE organization_id = :org_id AND id = :id')
                ->execute([':org_id' => $organizationId, ':id' => $matchId]);
            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            return ['ok' => false, 'message' => 'Could not initialize Super Over innings.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'scoring.super_over_created', 'match', $matchId, []);
        return ['ok' => true, 'message' => 'Super Over innings created. Start Super Over Innings 1 when ready.', 'status_code' => 201];
    }

    /**
     * Correct a previous ball non-destructively (reverses old event, appends replacement, rebuilds).
     *
     * @param array<string, mixed> $newInput
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function correctBall(int $organizationId, string $matchUuid, string $inningsUuid, string $targetEventUuid, array $newInput, string $reason, int $actorUserId): array
    {
        $match = $this->repo->findMatchForScoring($organizationId, $matchUuid);
        if (!$match) return ['ok' => false, 'message' => 'Match not found.', 'status_code' => 404];
        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $bpo = max(1, (int) $match['balls_per_over']);

        $innings = $this->repo->findInningsByUuid($organizationId, $matchId, $inningsUuid);
        if (!$innings) return ['ok' => false, 'message' => 'Innings not found.', 'status_code' => 404];
        $innId = (int) $innings['id'];

        $pdo = Database::connection();
        $this->txBegin($pdo);
        try {
            $state = $this->repo->lockInningsState($pdo, $organizationId, $innId);
            $orig = $this->repo->findEventByUuid($pdo, $organizationId, $innId, $targetEventUuid);
            if (!$state || !$orig) {
                $this->txRollback($pdo);
                return ['ok' => false, 'message' => 'Target ball event not found.', 'status_code' => 404];
            }

            $extraType = trim((string) ($newInput['extra_type'] ?? $orig['extra_type']));
            $rb = (int) ($newInput['runs_batter'] ?? $orig['runs_batter']);
            $re = (int) ($newInput['runs_extra'] ?? $orig['runs_extra']);
            $rp = (int) ($newInput['runs_penalty'] ?? $orig['runs_penalty']);
            $isBoundary = in_array($rb, [4, 6], true) && in_array($extraType, ['none', 'no_ball'], true);

            $calc = RunAndExtraCalculator::calculate($extraType, $rb, $re, $rp, $isBoundary, !empty($orig['is_free_hit']), [
                'wide_runs' => (int) $match['wide_runs'],
                'no_ball_runs' => (int) $match['no_ball_runs'],
                'free_hit_on_no_ball' => (int) $match['free_hit_on_no_ball'],
            ]);

            $prevSnap = $this->snapshotState($state);
            $replUuid = self::generateUuid();
            $nextSeq = $this->nextEventSeq($pdo, $organizationId, $innId);

            $pdo->prepare(
                'INSERT INTO ball_events (
                    uuid, organization_id, match_id, innings_id, event_seq, idempotency_key,
                    legal_ball_number, over_number, ball_in_over,
                    striker_player_id, non_striker_player_id, bowler_player_id,
                    is_legal_delivery, is_free_hit, runs_batter, runs_extra, runs_penalty,
                    total_runs, extra_type, is_boundary_four, is_boundary_six,
                    commentary_text, is_reversed, recorded_by_user_id
                ) VALUES (
                    :uuid, :org_id, :match_id, :inn_id, :seq, :ikey,
                    :legal_no, :over_no, :ball_in_over,
                    :striker, :non_striker, :bowler,
                    :is_legal, :is_fh, :rb, :re, :rp,
                    :total, :etype, :is_4, :is_6,
                    :comm, 0, :recorder
                )'
            )->execute([
                ':uuid'         => $replUuid,
                ':org_id'       => $organizationId,
                ':match_id'     => $matchId,
                ':inn_id'       => $innId,
                ':seq'          => $nextSeq,
                ':ikey'         => 'corr_' . self::generateUuid(),
                ':legal_no'     => (int) $orig['legal_ball_number'],
                ':over_no'      => (int) $orig['over_number'],
                ':ball_in_over' => (int) $orig['ball_in_over'],
                ':striker'      => (int) $orig['striker_player_id'],
                ':non_striker'  => (int) $orig['non_striker_player_id'],
                ':bowler'       => (int) $orig['bowler_player_id'],
                ':is_legal'     => $calc['is_legal_delivery'],
                ':is_fh'        => (int) $orig['is_free_hit'],
                ':rb'           => $calc['runs_batter'],
                ':re'           => $calc['runs_extra'],
                ':rp'           => $calc['runs_penalty'],
                ':total'        => $calc['total_runs'],
                ':etype'        => $calc['extra_type'],
                ':is_4'         => $calc['is_boundary_four'],
                ':is_6'         => $calc['is_boundary_six'],
                ':comm'         => mb_substr('Corrected: ' . trim($reason), 0, 255),
                ':recorder'     => $actorUserId,
            ]);
            $replId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE ball_events SET is_reversed = 1, reversed_by_event_id = :repl WHERE organization_id = :org_id AND id = :id')
                ->execute([':repl' => $replId, ':org_id' => $organizationId, ':id' => (int) $orig['id']]);

            $events = $this->repo->listAllEventsForInnings($pdo, $organizationId, $innId);
            $dismissals = $this->repo->listDismissalsForInnings($pdo, $organizationId, $innId);
            $rebuilt = ScorecardRebuilder::rebuild($events, $dismissals, $bpo);
            $st = $rebuilt['state'];
            $nextVer = (int) $state['state_version'] + 1;

            $this->persistRebuiltState($pdo, $organizationId, $innId, $st, $nextVer, $actorUserId);
            $this->repo->syncPlayerMatchStats($pdo, $organizationId, $tournId, $matchId, $innId, (int) $innings['batting_team_id'], (int) $innings['bowling_team_id'], $rebuilt);

            $pdo->prepare(
                'INSERT INTO scoring_revisions (
                    uuid, organization_id, match_id, innings_id, original_ball_event_id, replacement_ball_event_id,
                    revision_type, reason, previous_snapshot_json, new_snapshot_json, revised_by_user_id
                ) VALUES (
                    :uuid, :org_id, :match_id, :inn_id, :orig_id, :repl_id,
                    \'edit\', :reason, :prev_json, :new_json, :user_id
                )'
            )->execute([
                ':uuid'      => self::generateUuid(),
                ':org_id'    => $organizationId,
                ':match_id'  => $matchId,
                ':inn_id'    => $innId,
                ':orig_id'   => (int) $orig['id'],
                ':repl_id'   => $replId,
                ':reason'    => mb_substr(trim($reason) !== '' ? trim($reason) : 'Ball corrected', 0, 255),
                ':prev_json' => json_encode($prevSnap, JSON_UNESCAPED_UNICODE) ?: '{}',
                ':new_json'  => json_encode($st, JSON_UNESCAPED_UNICODE) ?: '{}',
                ':user_id'   => $actorUserId,
            ]);

            $this->txCommit($pdo);
        } catch (\Throwable $e) {
            $this->txRollback($pdo);
            Logger::error('Ball correction failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not correct ball.', 'status_code' => 500];
        }

        return ['ok' => true, 'message' => 'Previous ball corrected and scorecard rebuilt.', 'status_code' => 200];
    }

    /**
     * @param array<string, mixed> $match
     * @param array<string, mixed> $innings
     */
    private function finalizeInningsAndMaybeMatch(
        PDO $pdo,
        int $organizationId,
        array $match,
        array $innings,
        int $runs,
        int $wicketsLost,
        int $wicketsCap
    ): void {
        $matchId = (int) $match['id'];
        $innId = (int) $innings['id'];
        $innNo = (int) $innings['innings_number'];
        $isSuperOver = !empty($innings['is_super_over']);
        $now = utc_now();

        $pdo->prepare('UPDATE match_innings SET status = \'completed\', completed_at_utc = :now WHERE organization_id = :org_id AND id = :id')
            ->execute([':now' => $now, ':org_id' => $organizationId, ':id' => $innId]);

        $all = $this->repo->listInnings($organizationId, $matchId);

        // Odd innings (1, or 3 for Super Over) => set target for next innings & mark innings_break
        if (($innNo % 2) === 1) {
            foreach ($all as $next) {
                if ((int) $next['innings_number'] === $innNo + 1) {
                    $pdo->prepare('UPDATE match_innings SET target_runs = :target WHERE organization_id = :org_id AND id = :id')
                        ->execute([':target' => $runs + 1, ':org_id' => $organizationId, ':id' => (int) $next['id']]);
                    break;
                }
            }
            $pdo->prepare('UPDATE matches SET status = \'innings_break\' WHERE organization_id = :org_id AND id = :id')
                ->execute([':org_id' => $organizationId, ':id' => $matchId]);
            return;
        }

        // Even innings (2, or 4 for Super Over) => compute match result
        $prevInn = null;
        foreach ($all as $row) {
            if ((int) $row['innings_number'] === $innNo - 1) {
                $prevInn = $row;
                break;
            }
        }
        if (!$prevInn) {
            return;
        }

        $prevState = $this->repo->findInningsState($organizationId, (int) $prevInn['id']);
        $firstRuns = $prevState ? (int) $prevState['total_runs'] : 0;

        $outcome = MatchResultCalculator::computeResult(
            (int) $prevInn['batting_team_id'],
            (string) $prevInn['batting_team_name'],
            $firstRuns,
            (int) $innings['batting_team_id'],
            (string) $innings['batting_team_name'],
            $runs,
            $wicketsLost,
            $wicketsCap,
            $isSuperOver
        );

        $pdo->prepare(
            'UPDATE matches
             SET status = :st, winner_team_id = :winner, win_margin_runs = :mr,
                 win_margin_wickets = :mw, result_summary = :summary, completed_at_utc = :now
             WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':st'      => $outcome['status'],
            ':winner'  => $outcome['winner_team_id'],
            ':mr'      => $outcome['win_margin_runs'],
            ':mw'      => $outcome['win_margin_wickets'],
            ':summary' => $outcome['result_summary'],
            ':now'     => $outcome['status'] === 'completed' ? $now : null,
            ':org_id'  => $organizationId,
            ':id'      => $matchId,
        ]);
    }

    /** @param array<string, mixed> $st */
    private function persistRebuiltState(PDO $pdo, int $organizationId, int $innId, array $st, int $nextVersion, int $actorUserId): void
    {
        $pdo->prepare(
            'UPDATE innings_state
             SET state_version = :ver, last_event_seq = :seq,
                 total_runs = :runs, wickets_lost = :wkts, legal_balls = :lb,
                 extras_total = :extras, wides = :wides, no_balls = :nbs,
                 byes = :byes, leg_byes = :lbs, penalties = :pen,
                 fours = :fours, sixes = :sixes,
                 striker_player_id = :striker, non_striker_player_id = :non_striker,
                 current_bowler_player_id = :bowler, free_hit_pending = :fh,
                 controller_user_id = :ctrl, controller_locked_at_utc = :now
             WHERE organization_id = :org_id AND innings_id = :inn_id'
        )->execute([
            ':ver'         => $nextVersion,
            ':seq'         => $st['last_event_seq'],
            ':runs'        => $st['total_runs'],
            ':wkts'        => $st['wickets_lost'],
            ':lb'          => $st['legal_balls'],
            ':extras'      => $st['extras_total'],
            ':wides'       => $st['wides'],
            ':nbs'         => $st['no_balls'],
            ':byes'        => $st['byes'],
            ':lbs'         => $st['leg_byes'],
            ':pen'         => $st['penalties'],
            ':fours'       => $st['fours'],
            ':sixes'       => $st['sixes'],
            ':striker'     => $st['striker_player_id'],
            ':non_striker' => $st['non_striker_player_id'],
            ':bowler'      => $st['current_bowler_player_id'],
            ':fh'          => $st['free_hit_pending'],
            ':ctrl'        => $actorUserId,
            ':now'         => utc_now(),
            ':org_id'      => $organizationId,
            ':inn_id'      => $innId,
        ]);
    }

    /** @param array<string, mixed> $state @return array<string, mixed> */
    private function snapshotState(array $state): array
    {
        return [
            'state_version'            => (int) ($state['state_version'] ?? 0),
            'total_runs'               => (int) ($state['total_runs'] ?? 0),
            'wickets_lost'             => (int) ($state['wickets_lost'] ?? 0),
            'legal_balls'              => (int) ($state['legal_balls'] ?? 0),
            'extras_total'             => (int) ($state['extras_total'] ?? 0),
            'free_hit_pending'         => (int) ($state['free_hit_pending'] ?? 0),
            'striker_player_id'        => $state['striker_player_id'] ?? null,
            'non_striker_player_id'    => $state['non_striker_player_id'] ?? null,
            'current_bowler_player_id' => $state['current_bowler_player_id'] ?? null,
        ];
    }

    private static function generateUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** @param array<string, mixed> $newValues */
    private static function audit(int $orgId, int $userId, string $action, string $entityType, int $entityId, array $newValues): void
    {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO audit_logs (organization_id, user_id, action, entity_type, entity_id, new_values_json, ip_address, user_agent)
                 VALUES (:org_id, :user_id, :action, :entity_type, :entity_id, :new_json, :ip, :ua)'
            );
            $stmt->execute([
                ':org_id'      => $orgId,
                ':user_id'     => $userId > 0 ? $userId : null,
                ':action'      => $action,
                ':entity_type' => $entityType,
                ':entity_id'   => $entityId,
                ':new_json'    => json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':ip'          => isset($_SERVER['REMOTE_ADDR']) ? mb_substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
                ':ua'          => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Audit log failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Deterministically order queued offline scoring events by client_seq,
     * breaking ties by created_at_ms and event_uuid.
     *
     * @param array<int, array<string, mixed>> $events
     * @return array<int, array<string, mixed>>
     */
    public static function sortOfflineQueueEvents(array $events): array
    {
        $list = array_values(array_filter($events, 'is_array'));
        usort($list, static function (array $a, array $b): int {
            $seqA = (int) ($a['client_seq'] ?? 0);
            $seqB = (int) ($b['client_seq'] ?? 0);
            if ($seqA !== $seqB) {
                return $seqA <=> $seqB;
            }
            $tsA = (int) ($a['created_at_ms'] ?? 0);
            $tsB = (int) ($b['created_at_ms'] ?? 0);
            if ($tsA !== $tsB) {
                return $tsA <=> $tsB;
            }
            return strcmp((string) ($a['event_uuid'] ?? ''), (string) ($b['event_uuid'] ?? ''));
        });
        return $list;
    }

    /**
     * Synchronize a batch of offline-queued ball events sequentially.
     * Strictly server-authoritative: halts immediately on any 409 conflict
     * (controller lock mismatch or state_version divergence) or 422 validation error.
     * Never silently merges two independent scorers' events.
     *
     * @param array<int, array<string, mixed>> $events
     * @return array<string, mixed>
     */
    public function syncOfflineBatch(
        int $organizationId,
        string $matchUuid,
        string $inningsUuid,
        array $events,
        int $actorUserId
    ): array {
        if ($events === []) {
            return [
                'ok'                    => true,
                'status_code'           => 200,
                'message'               => 'No offline events to synchronize.',
                'synced_event_uuids'    => [],
                'duplicate_event_uuids' => [],
                'halted_on_conflict'    => false,
                'failed_event_uuid'     => null,
                'failed_reason'         => null,
                'server_state_version'  => null,
            ];
        }

        if (count($events) > 100) {
            return [
                'ok'                    => false,
                'status_code'           => 422,
                'message'               => 'Offline sync batch exceeds the 100-event limit.',
                'synced_event_uuids'    => [],
                'duplicate_event_uuids' => [],
                'halted_on_conflict'    => false,
                'failed_event_uuid'     => null,
                'failed_reason'         => 'Batch too large.',
                'server_state_version'  => null,
            ];
        }

        $ordered = self::sortOfflineQueueEvents($events);
        $syncedUuids = [];
        $duplicateUuids = [];
        $chainVersion = null;
        $lastServerVersion = null;

        foreach ($ordered as $event) {
            $eventUuid = trim((string) ($event['event_uuid'] ?? ($event['idempotency_key'] ?? '')));
            if ($eventUuid === '' || strlen($eventUuid) > 120 || !preg_match('/^[a-zA-Z0-9._:-]+$/', $eventUuid)) {
                return [
                    'ok'                    => false,
                    'status_code'           => 422,
                    'message'               => 'Each offline event must contain a valid event_uuid.',
                    'synced_event_uuids'    => $syncedUuids,
                    'duplicate_event_uuids' => $duplicateUuids,
                    'halted_on_conflict'    => false,
                    'failed_event_uuid'     => $eventUuid !== '' ? $eventUuid : null,
                    'failed_reason'         => 'Invalid or missing event_uuid.',
                    'server_state_version'  => $lastServerVersion,
                ];
            }

            $payload = $event;
            $payload['idempotency_key'] = $eventUuid;

            // Chain forward ONLY after a newly committed delivery in this batch;
            // otherwise require an explicit numeric expected_state_version so stale
            // offline batches cannot bypass optimistic concurrency checks.
            if ($chainVersion !== null) {
                $payload['expected_state_version'] = $chainVersion;
            } elseif (isset($event['expected_state_version']) && is_numeric($event['expected_state_version']) && (int) $event['expected_state_version'] >= 0) {
                $payload['expected_state_version'] = (int) $event['expected_state_version'];
            } else {
                return [
                    'ok'                    => false,
                    'status_code'           => 422,
                    'message'               => 'Each offline event must include expected_state_version.',
                    'synced_event_uuids'    => $syncedUuids,
                    'duplicate_event_uuids' => $duplicateUuids,
                    'halted_on_conflict'    => false,
                    'failed_event_uuid'     => $eventUuid,
                    'failed_reason'         => 'Missing expected_state_version.',
                    'server_state_version'  => $lastServerVersion,
                ];
            }

            $res = $this->recordBall($organizationId, $matchUuid, $inningsUuid, $payload, $actorUserId);
            if (isset($res['state_version']) && is_numeric($res['state_version'])) {
                $lastServerVersion = (int) $res['state_version'];
            }

            if (empty($res['ok'])) {
                $statusCode = (int) ($res['status_code'] ?? 422);
                $isConflict = $statusCode === 409;
                return [
                    'ok'                    => false,
                    'status_code'           => $statusCode,
                    'message'               => (string) ($res['message'] ?? 'Offline event synchronization halted.'),
                    'synced_event_uuids'    => $syncedUuids,
                    'duplicate_event_uuids' => $duplicateUuids,
                    'halted_on_conflict'    => $isConflict,
                    'failed_event_uuid'     => $eventUuid,
                    'failed_reason'         => (string) ($res['message'] ?? 'Rejected by authoritative server state.'),
                    'server_state_version'  => $lastServerVersion,
                ];
            }

            if (!empty($res['idempotent_replay'])) {
                $duplicateUuids[] = $eventUuid;
            } else {
                $syncedUuids[] = $eventUuid;
                if (isset($res['state_version']) && is_numeric($res['state_version'])) {
                    $chainVersion = (int) $res['state_version'];
                }
            }
        }

        return [
            'ok'                    => true,
            'status_code'           => 200,
            'message'               => sprintf(
                'Synchronized %d event(s) (%d duplicate(s) skipped).',
                count($syncedUuids),
                count($duplicateUuids)
            ),
            'synced_event_uuids'    => $syncedUuids,
            'duplicate_event_uuids' => $duplicateUuids,
            'halted_on_conflict'    => false,
            'failed_event_uuid'     => null,
            'failed_reason'         => null,
            'server_state_version'  => $lastServerVersion,
        ];
    }

    private int $txDepth = 0;

    private function txBegin(\PDO $pdo): void {
        if ($pdo->inTransaction()) {
            $this->txDepth++;
            $pdo->exec("SAVEPOINT hk_se_" . $this->txDepth);
        } else {
            $this->txDepth = 0;
            $pdo->beginTransaction();
        }
    }

    private function txCommit(\PDO $pdo): void {
        if ($this->txDepth > 0) {
            $pdo->exec("RELEASE SAVEPOINT hk_se_" . $this->txDepth);
            $this->txDepth--;
        } else {
            $pdo->commit();
        }
    }

    private function txRollback(\PDO $pdo): void {
        if ($this->txDepth > 0) {
            $pdo->exec("ROLLBACK TO SAVEPOINT hk_se_" . $this->txDepth);
            $pdo->exec("RELEASE SAVEPOINT hk_se_" . $this->txDepth);
            $this->txDepth--;
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private function nextEventSeq(\PDO $pdo, int $organizationId, int $inningsId): int {
        $stmt = $pdo->prepare("SELECT COALESCE(MAX(event_seq), 0) + 1 FROM ball_events WHERE organization_id = :org_id AND innings_id = :inn_id");
        $stmt->execute([':org_id' => $organizationId, ':inn_id' => $inningsId]);
        return (int) $stmt->fetchColumn();
    }
}
