<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\MatchRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\VenueRepository;
use PDO;

/**
 * Multi-Tenant Match & Fixture Management Service.
 *
 * Enforces:
 * - Strict server-verified $organizationId scoping on every lookup and write.
 * - Team A and Team B MUST be distinct and registered in the target tournament.
 * - Stage/Group MUST belong to the target tournament; Venue MUST belong to org.
 * - Officials with user_id MUST be active members of the target organization.
 * - Completed/live/abandoned matches are NEVER modified by fixture regeneration.
 * - Playing XI supports max 11 XI + substitutes per team and is locked once completed.
 * - Legal balls per innings are stored strictly as integers (never decimal overs).
 */
final class MatchService
{
    public const ALLOWED_STATUSES = [
        'scheduled'     => 'Scheduled',
        'toss'          => 'Toss',
        'live'          => 'Live',
        'innings_break' => 'Innings Break',
        'completed'     => 'Completed',
        'abandoned'     => 'Abandoned',
        'postponed'     => 'Postponed',
    ];

    public const PROTECTED_STATUSES = ['completed', 'tied', 'no_result', 'abandoned', 'live', 'innings_break', 'super_over'];

    public const OFFICIAL_ROLES = [
        'primary_scorer'    => 'Primary Scorer',
        'assistant_scorer'  => 'Assistant Scorer',
        'on_field_umpire_1' => 'On-Field Umpire 1',
        'on_field_umpire_2' => 'On-Field Umpire 2',
        'third_umpire'      => 'Third Umpire',
        'match_referee'     => 'Match Referee',
        'match_manager'     => 'Match Manager',
        'commentator'       => 'Commentator',
    ];

    public const ALLOWED_TOSS_DECISIONS = [
        'bat'  => 'Bat First',
        'bowl' => 'Bowl First',
    ];

    public const ALLOWED_VISIBILITIES = [
        'public'   => 'Public',
        'unlisted' => 'Unlisted',
        'private'  => 'Private',
    ];

    private MatchRepository $matches;
    private TournamentRepository $tournaments;
    private VenueRepository $venues;

    public function __construct(
        ?MatchRepository $matches = null,
        ?TournamentRepository $tournaments = null,
        ?VenueRepository $venues = null
    ) {
        $this->matches = $matches ?? new MatchRepository();
        $this->tournaments = $tournaments ?? new TournamentRepository();
        $this->venues = $venues ?? new VenueRepository();
    }

    public function repository(): MatchRepository
    {
        return $this->matches;
    }

    /**
     * Derive batting-first team ID deterministically from toss winner and decision.
     */
    public static function resolveBattingFirstTeamId(
        int $teamAId,
        int $teamBId,
        ?int $tossWinnerTeamId,
        ?string $tossDecision
    ): ?int {
        if ($tossWinnerTeamId === null || $tossDecision === null) {
            return null;
        }
        if ($tossWinnerTeamId !== $teamAId && $tossWinnerTeamId !== $teamBId) {
            return null;
        }
        if ($tossDecision === 'bat') {
            return $tossWinnerTeamId;
        }
        if ($tossDecision === 'bowl') {
            return $tossWinnerTeamId === $teamAId ? $teamBId : $teamAId;
        }
        return null;
    }

    /**
     * Validate core match status string against the 7 allowed Phase 7 statuses.
     */
    public static function isValidStatus(string $status): bool
    {
        return array_key_exists($status, self::ALLOWED_STATUSES);
    }

    /**
     * Parse an organizer-entered date/time (wall clock in the display timezone,
     * APP_TIMEZONE = Asia/Kolkata by default) into a UTC DATETIME string.
     */
    public static function parseDateTimeToUtc(?string $raw, ?\DateTimeZone $tz = null): ?string
    {
        $val = str_replace('T', ' ', trim((string) $raw));
        if ($val === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            $val .= ' 09:00';
        }
        $zone = $tz ?? app_tz();
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $val, $zone);
            $errs = \DateTimeImmutable::getLastErrors();
            if ($dt instanceof \DateTimeImmutable && ($errs === false || ($errs['warning_count'] === 0 && $errs['error_count'] === 0))) {
                return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, match?: array<string, mixed>}
     */
    public function create(int $organizationId, array $input, int $actorUserId): array
    {
        $resolved = $this->resolveAndValidateMatchPayload($organizationId, $input, null);
        if (!$resolved['ok']) {
            return $resolved;
        }
        $d = $resolved['data'];
        $pdo = Database::connection();
        $uuid = self::generateUuid();

        $matchNumber = $d['match_number'] ?? $this->matches->nextMatchNumber($organizationId, $d['tournament_id']);

        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO matches (
                    uuid, organization_id, tournament_id, stage_id, group_id, venue_id,
                    match_number, fixture_round, title, team_a_id, team_b_id,
                    scheduled_at_utc, overs_per_innings, balls_per_over, max_legal_balls_per_innings,
                    status, status_notes, visibility, created_by_user_id
                ) VALUES (
                    :uuid, :org_id, :tourn_id, :stage_id, :group_id, :venue_id,
                    :match_number, :fixture_round, :title, :team_a_id, :team_b_id,
                    :scheduled_at_utc, :overs, :bpo, :max_balls,
                    :status, :status_notes, :visibility, :creator
                )'
            );
            $stmt->execute([
                ':uuid'             => $uuid,
                ':org_id'           => $organizationId,
                ':tourn_id'         => $d['tournament_id'],
                ':stage_id'         => $d['stage_id'],
                ':group_id'         => $d['group_id'],
                ':venue_id'         => $d['venue_id'],
                ':match_number'     => $matchNumber,
                ':fixture_round'    => $d['fixture_round'],
                ':title'            => $d['title'],
                ':team_a_id'        => $d['team_a_id'],
                ':team_b_id'        => $d['team_b_id'],
                ':scheduled_at_utc' => $d['scheduled_at_utc'],
                ':overs'            => $d['overs_per_innings'],
                ':bpo'              => $d['balls_per_over'],
                ':max_balls'        => $d['max_legal_balls_per_innings'],
                ':status'           => $d['status'],
                ':status_notes'     => $d['status_notes'],
                ':visibility'       => $d['visibility'],
                ':creator'          => $actorUserId > 0 ? $actorUserId : null,
            ]);
            $matchId = (int) $pdo->lastInsertId();

            // Optional inline official assignments from creation form
            $this->applyInlineOfficials($pdo, $organizationId, $matchId, $input);

            if ($ownsTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Failed creating match', ['org_id' => $organizationId, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not create match. Verify tournament teams and venue.', 'status_code' => 500, 'errors' => []];
        }

        self::audit($organizationId, $actorUserId, 'match.created', 'match', $matchId, [
            'match_uuid'    => $uuid,
            'tournament_id' => $d['tournament_id'],
            'team_a_id'     => $d['team_a_id'],
            'team_b_id'     => $d['team_b_id'],
        ]);

        return [
            'ok'          => true,
            'message'     => 'Match created successfully.',
            'status_code' => 201,
            'errors'      => [],
            'match'       => $this->matches->findByUuid($organizationId, $uuid) ?? ['uuid' => $uuid],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, match?: array<string, mixed>}
     */
    public function update(int $organizationId, string $matchUuid, array $input, int $actorUserId): array
    {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404, 'errors' => []];
        }

        $matchId = (int) $existing['id'];
        $hasBalls = $this->matches->hasBallEvents($organizationId, $matchId);

        $resolved = $this->resolveAndValidateMatchPayload($organizationId, $input, $existing);
        if (!$resolved['ok']) {
            return $resolved;
        }
        $d = $resolved['data'];

        if ($hasBalls && ($d['team_a_id'] !== (int) $existing['team_a_id'] || $d['team_b_id'] !== (int) $existing['team_b_id'])) {
            return [
                'ok'          => false,
                'message'     => 'Cannot change teams after scoring balls have been recorded.',
                'status_code' => 422,
                'errors'      => ['team_a_uuid' => ['Teams are locked once scoring has started.']],
            ];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE matches
             SET stage_id = :stage_id,
                 group_id = :group_id,
                 venue_id = :venue_id,
                 match_number = :match_number,
                 fixture_round = :fixture_round,
                 title = :title,
                 team_a_id = :team_a_id,
                 team_b_id = :team_b_id,
                 scheduled_at_utc = :scheduled_at_utc,
                 overs_per_innings = :overs,
                 balls_per_over = :bpo,
                 max_legal_balls_per_innings = :max_balls,
                 status = :status,
                 status_notes = :status_notes,
                 visibility = :visibility
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':stage_id'         => $d['stage_id'],
            ':group_id'         => $d['group_id'],
            ':venue_id'         => $d['venue_id'],
            ':match_number'     => $d['match_number'] ?? $existing['match_number'],
            ':fixture_round'    => $d['fixture_round'],
            ':title'            => $d['title'],
            ':team_a_id'        => $d['team_a_id'],
            ':team_b_id'        => $d['team_b_id'],
            ':scheduled_at_utc' => $d['scheduled_at_utc'],
            ':overs'            => $d['overs_per_innings'],
            ':bpo'              => $d['balls_per_over'],
            ':max_balls'        => $d['max_legal_balls_per_innings'],
            ':status'           => $d['status'],
            ':status_notes'     => $d['status_notes'],
            ':visibility'       => $d['visibility'],
            ':org_id'           => $organizationId,
            ':id'               => $matchId,
        ]);

        self::audit($organizationId, $actorUserId, 'match.updated', 'match', $matchId, [
            'status'           => $d['status'],
            'scheduled_at_utc' => $d['scheduled_at_utc'],
            'venue_id'         => $d['venue_id'],
        ]);

        return [
            'ok'          => true,
            'message'     => 'Match updated successfully.',
            'status_code' => 200,
            'errors'      => [],
            'match'       => $this->matches->findByUuid($organizationId, $matchUuid) ?? $existing,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int, match?: array<string, mixed>} */
    public function updateStatus(int $organizationId, string $matchUuid, string $status, ?string $notes, int $actorUserId): array
    {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }

        $cleanStatus = trim($status);
        if (!self::isValidStatus($cleanStatus)) {
            return ['ok' => false, 'message' => 'Invalid match status.', 'status_code' => 422];
        }

        $now = utc_now();
        $startedAt = $existing['started_at_utc'];
        $completedAt = $existing['completed_at_utc'];

        if (in_array($cleanStatus, ['toss', 'live'], true) && empty($startedAt)) {
            $startedAt = $now;
        }
        if (in_array($cleanStatus, ['completed', 'abandoned'], true) && empty($completedAt)) {
            $completedAt = $now;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE matches
             SET status = :status,
                 status_notes = :notes,
                 started_at_utc = :started_at,
                 completed_at_utc = :completed_at
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':status'       => $cleanStatus,
            ':notes'        => self::nullIfEmpty((string) $notes, 255),
            ':started_at'   => $startedAt,
            ':completed_at' => $completedAt,
            ':org_id'       => $organizationId,
            ':id'           => (int) $existing['id'],
        ]);

        self::audit($organizationId, $actorUserId, 'match.status_changed', 'match', (int) $existing['id'], [
            'from'  => $existing['status'],
            'to'    => $cleanStatus,
            'notes' => self::nullIfEmpty((string) $notes, 255),
        ]);

        return [
            'ok'          => true,
            'message'     => 'Match status updated to ' . self::ALLOWED_STATUSES[$cleanStatus] . '.',
            'status_code' => 200,
            'match'       => $this->matches->findByUuid($organizationId, $matchUuid) ?? $existing,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int, match?: array<string, mixed>} */
    public function reschedule(
        int $organizationId,
        string $matchUuid,
        ?string $newScheduledRaw,
        ?string $venueUuid,
        ?string $reason,
        int $actorUserId
    ): array {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }
        if (in_array((string) $existing['status'], ['completed', 'abandoned'], true)) {
            return ['ok' => false, 'message' => 'Completed or abandoned matches cannot be rescheduled.', 'status_code' => 422];
        }

        $parsedUtc = self::parseDateTimeToUtc($newScheduledRaw);
        if ($parsedUtc === null) {
            return ['ok' => false, 'message' => 'Please provide a valid reschedule date and time.', 'status_code' => 422];
        }

        $venueId = $existing['venue_id'] !== null ? (int) $existing['venue_id'] : null;
        if ($venueUuid !== null && trim($venueUuid) !== '') {
            $venue = $this->venues->findByUuid($organizationId, trim($venueUuid));
            if (!$venue) {
                return ['ok' => false, 'message' => 'Selected venue does not belong to your organization.', 'status_code' => 422];
            }
            $venueId = (int) $venue['id'];
        }

        $nextStatus = (string) $existing['status'] === 'postponed' ? 'scheduled' : (string) $existing['status'];
        $cleanNotes = self::nullIfEmpty((string) $reason, 255) ?? 'Match rescheduled.';

        $stmt = Database::connection()->prepare(
            'UPDATE matches
             SET scheduled_at_utc = :scheduled, venue_id = :venue_id, status = :status, status_notes = :notes
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':scheduled' => $parsedUtc,
            ':venue_id'  => $venueId,
            ':status'    => $nextStatus,
            ':notes'     => $cleanNotes,
            ':org_id'    => $organizationId,
            ':id'        => (int) $existing['id'],
        ]);

        self::audit($organizationId, $actorUserId, 'match.rescheduled', 'match', (int) $existing['id'], [
            'old_scheduled_at_utc' => $existing['scheduled_at_utc'],
            'new_scheduled_at_utc' => $parsedUtc,
            'venue_id'             => $venueId,
            'reason'               => $cleanNotes,
        ]);

        return [
            'ok'          => true,
            'message'     => 'Match rescheduled successfully.',
            'status_code' => 200,
            'match'       => $this->matches->findByUuid($organizationId, $matchUuid) ?? $existing,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function cancel(int $organizationId, string $matchUuid, string $targetStatus, ?string $reason, int $actorUserId): array
    {
        $safeTarget = $targetStatus === 'postponed' ? 'postponed' : 'abandoned';
        $note = self::nullIfEmpty((string) $reason, 255) ?? ($safeTarget === 'postponed' ? 'Match postponed.' : 'Match cancelled / abandoned.');
        return $this->updateStatus($organizationId, $matchUuid, $safeTarget, $note, $actorUserId);
    }

    /**
     * Save Toss Winner, Toss Decision, derived Batting First team, and sync pending innings.
     *
     * @return array{ok: bool, message: string, status_code: int, batting_first_team_id?: int}
     */
    public function saveTossSetup(
        int $organizationId,
        string $matchUuid,
        string $tossWinnerTeamUuid,
        string $tossDecision,
        int $actorUserId,
        ?string $battingFirstTeamUuid = null
    ): array {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }

        $matchId = (int) $existing['id'];
        if ($this->matches->hasBallEvents($organizationId, $matchId)) {
            return ['ok' => false, 'message' => 'Toss cannot be changed after ball-by-ball scoring has started.', 'status_code' => 422];
        }

        $teamAId = (int) $existing['team_a_id'];
        $teamBId = (int) $existing['team_b_id'];
        $teamAUuid = (string) $existing['team_a_uuid'];
        $teamBUuid = (string) $existing['team_b_uuid'];

        $tossWinnerId = match ($tossWinnerTeamUuid) {
            $teamAUuid => $teamAId,
            $teamBUuid => $teamBId,
            default    => null,
        };
        if ($tossWinnerId === null) {
            return ['ok' => false, 'message' => 'Toss winner must be one of the two match teams.', 'status_code' => 422];
        }

        $cleanDecision = trim($tossDecision);
        if (!array_key_exists($cleanDecision, self::ALLOWED_TOSS_DECISIONS)) {
            return ['ok' => false, 'message' => 'Toss decision must be either bat or bowl.', 'status_code' => 422];
        }

        $battingFirstId = self::resolveBattingFirstTeamId($teamAId, $teamBId, $tossWinnerId, $cleanDecision);
        if ($battingFirstId === null) {
            return ['ok' => false, 'message' => 'Unable to determine batting-first team.', 'status_code' => 422];
        }

        // If user explicitly sent batting_first_team_uuid, verify consistency
        if ($battingFirstTeamUuid !== null && trim($battingFirstTeamUuid) !== '') {
            $explicitId = $battingFirstTeamUuid === $teamAUuid ? $teamAId : ($battingFirstTeamUuid === $teamBUuid ? $teamBId : null);
            if ($explicitId === null || $explicitId !== $battingFirstId) {
                return ['ok' => false, 'message' => 'Batting-first team must match toss winner and decision.', 'status_code' => 422];
            }
        }

        $bowlingFirstId = $battingFirstId === $teamAId ? $teamBId : $teamAId;
        $maxBalls = (int) $existing['max_legal_balls_per_innings'];
        $newStatus = (string) $existing['status'] === 'scheduled' ? 'toss' : (string) $existing['status'];

        $pdo = Database::connection();
        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare(
                'UPDATE matches
                 SET toss_winner_team_id = :winner,
                     toss_decision = :decision,
                     status = :status,
                     started_at_utc = COALESCE(started_at_utc, :now)
                 WHERE organization_id = :org_id AND id = :id'
            );
            $stmt->execute([
                ':winner'   => $tossWinnerId,
                ':decision' => $cleanDecision,
                ':status'   => $newStatus,
                ':now'      => utc_now(),
                ':org_id'   => $organizationId,
                ':id'       => $matchId,
            ]);

            // Create or update pending innings #1 and #2 (zero scoring logic)
            $this->upsertPendingInnings($pdo, $organizationId, (int) $existing['tournament_id'], $matchId, 1, $battingFirstId, $bowlingFirstId, $maxBalls);
            $this->upsertPendingInnings($pdo, $organizationId, (int) $existing['tournament_id'], $matchId, 2, $bowlingFirstId, $battingFirstId, $maxBalls);

            if ($ownsTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Failed saving toss setup', ['match_uuid' => $matchUuid, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not save toss configuration.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'match.toss_saved', 'match', $matchId, [
            'toss_winner_team_id'   => $tossWinnerId,
            'toss_decision'         => $cleanDecision,
            'batting_first_team_id' => $battingFirstId,
        ]);

        return [
            'ok'                    => true,
            'message'               => 'Toss setup and batting order saved.',
            'status_code'           => 200,
            'batting_first_team_id' => $battingFirstId,
        ];
    }

    /**
     * Assign a scorer, assistant scorer, umpire, referee, or match manager.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function assignOfficial(int $organizationId, string $matchUuid, array $input, int $actorUserId): array
    {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }

        $role = trim((string) ($input['official_role'] ?? ''));
        if (!array_key_exists($role, self::OFFICIAL_ROLES)) {
            return ['ok' => false, 'message' => 'Please select a valid official role.', 'status_code' => 422];
        }

        $userUuid = trim((string) ($input['user_uuid'] ?? ''));
        $officialName = trim((string) ($input['official_name'] ?? ''));
        $phone = self::nullIfEmpty((string) ($input['phone'] ?? ''), 30);
        $userId = null;

        if ($userUuid !== '') {
            $member = $this->matches->findActiveOrgMemberByUserUuid($organizationId, $userUuid);
            if (!$member) {
                return ['ok' => false, 'message' => 'Selected user is not an active member of your organization.', 'status_code' => 422];
            }
            $userId = (int) $member['user_id'];
            if ($officialName === '') {
                $officialName = (string) $member['full_name'];
            }
            if ($phone === null && !empty($member['phone'])) {
                $phone = mb_substr((string) $member['phone'], 0, 30);
            }
        }

        if ($officialName === '' || mb_strlen($officialName) < 2) {
            return ['ok' => false, 'message' => 'Please enter an official name or select an organization member.', 'status_code' => 422];
        }

        $matchId = (int) $existing['id'];
        $pdo = Database::connection();

        // Replace single-slot roles cleanly so there aren't conflicting primary scorers/umpires
        $singleSlotRoles = ['primary_scorer', 'on_field_umpire_1', 'on_field_umpire_2', 'third_umpire', 'match_referee', 'match_manager'];
        if (in_array($role, $singleSlotRoles, true)) {
            $del = $pdo->prepare(
                'DELETE FROM match_officials WHERE organization_id = :org_id AND match_id = :match_id AND official_role = :role'
            );
            $del->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':role' => $role]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO match_officials (uuid, organization_id, match_id, user_id, official_role, official_name, phone)
             VALUES (:uuid, :org_id, :match_id, :user_id, :role, :name, :phone)'
        );
        $stmt->execute([
            ':uuid'     => self::generateUuid(),
            ':org_id'   => $organizationId,
            ':match_id' => $matchId,
            ':user_id'  => $userId,
            ':role'     => $role,
            ':name'     => mb_substr($officialName, 0, 150),
            ':phone'    => $phone,
        ]);

        self::audit($organizationId, $actorUserId, 'match.official_assigned', 'match', $matchId, [
            'role'          => $role,
            'official_name' => $officialName,
            'user_id'       => $userId,
        ]);

        return ['ok' => true, 'message' => self::OFFICIAL_ROLES[$role] . ' assigned.', 'status_code' => 201];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function removeOfficial(int $organizationId, string $matchUuid, string $officialUuid, int $actorUserId): array
    {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }
        $matchId = (int) $existing['id'];
        $official = $this->matches->findOfficialByUuid($organizationId, $matchId, $officialUuid);
        if (!$official) {
            return ['ok' => false, 'message' => 'Official assignment not found.', 'status_code' => 404];
        }

        $stmt = Database::connection()->prepare(
            'DELETE FROM match_officials WHERE organization_id = :org_id AND match_id = :match_id AND id = :id'
        );
        $stmt->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':id' => (int) $official['id']]);

        self::audit($organizationId, $actorUserId, 'match.official_removed', 'match', $matchId, ['role' => $official['official_role']]);

        return ['ok' => true, 'message' => 'Official removed from match.', 'status_code' => 200];
    }

    /**
     * Save Playing XI & Substitute Players for one side of a match.
     *
     * @param string[] $playingXiUuids
     * @param string[] $substituteUuids
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function savePlayingXi(
        int $organizationId,
        string $matchUuid,
        string $teamUuid,
        array $playingXiUuids,
        array $substituteUuids,
        ?string $captainUuid,
        ?string $viceCaptainUuid,
        ?string $wicketKeeperUuid,
        int $actorUserId
    ): array {
        $existing = $this->matches->findByUuid($organizationId, $matchUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Match not found in your organization.', 'status_code' => 404];
        }

        $matchId = (int) $existing['id'];
        if (in_array((string) $existing['status'], ['completed', 'abandoned'], true)) {
            return ['ok' => false, 'message' => 'Historical Playing XI cannot be modified for completed or abandoned matches.', 'status_code' => 422];
        }

        $teamId = match ($teamUuid) {
            (string) $existing['team_a_uuid'] => (int) $existing['team_a_id'],
            (string) $existing['team_b_uuid'] => (int) $existing['team_b_id'],
            default => null,
        };
        if ($teamId === null) {
            return ['ok' => false, 'message' => 'Selected team is not part of this match.', 'status_code' => 422];
        }

        $xi = array_values(array_unique(array_filter(array_map('trim', $playingXiUuids), static fn (string $s): bool => $s !== '')));
        $subs = array_values(array_unique(array_filter(array_map('trim', $substituteUuids), static fn (string $s): bool => $s !== '')));

        // Prevent a player from appearing in both XI and substitutes
        $subs = array_values(array_diff($subs, $xi));

        if (count($xi) > 11) {
            return ['ok' => false, 'message' => 'Playing XI cannot exceed 11 players.', 'status_code' => 422];
        }
        if (count($subs) > 10) {
            return ['ok' => false, 'message' => 'Substitute bench cannot exceed 10 players.', 'status_code' => 422];
        }

        $allUuids = array_values(array_merge($xi, $subs));
        $playerIdMap = [];

        if ($allUuids !== []) {
            $placeholders = [];
            $params = [':org_id' => $organizationId];
            foreach ($allUuids as $i => $pu) {
                $ph = ':pu_' . $i;
                $placeholders[] = $ph;
                $params[$ph] = $pu;
            }
            $stmt = Database::connection()->prepare(
                'SELECT id, uuid FROM players WHERE organization_id = :org_id AND status <> \'archived\' AND uuid IN (' . implode(', ', $placeholders) . ')'
            );
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $playerIdMap[(string) $row['uuid']] = (int) $row['id'];
            }

            if (count($playerIdMap) !== count($allUuids)) {
                return ['ok' => false, 'message' => 'One or more selected players do not belong to your organization.', 'status_code' => 422];
            }
        }

        $pdo = Database::connection();
        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $del = $pdo->prepare(
                'DELETE FROM match_players WHERE organization_id = :org_id AND match_id = :match_id AND team_id = :team_id'
            );
            $del->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':team_id' => $teamId]);

            $ins = $pdo->prepare(
                'INSERT INTO match_players (
                    uuid, organization_id, tournament_id, match_id, team_id, player_id,
                    batting_order, is_playing_xi, is_captain, is_vice_captain, is_wicket_keeper, is_substitute
                ) VALUES (
                    :uuid, :org_id, :tourn_id, :match_id, :team_id, :player_id,
                    :order_no, :is_xi, :is_c, :is_vc, :is_wk, :is_sub
                )'
            );

            $order = 1;
            foreach ($xi as $pu) {
                $ins->execute([
                    ':uuid'      => self::generateUuid(),
                    ':org_id'    => $organizationId,
                    ':tourn_id'  => (int) $existing['tournament_id'],
                    ':match_id'  => $matchId,
                    ':team_id'   => $teamId,
                    ':player_id' => $playerIdMap[$pu],
                    ':order_no'  => $order++,
                    ':is_xi'     => 1,
                    ':is_c'      => ($captainUuid === $pu) ? 1 : 0,
                    ':is_vc'     => ($viceCaptainUuid === $pu && $viceCaptainUuid !== $captainUuid) ? 1 : 0,
                    ':is_wk'     => ($wicketKeeperUuid === $pu) ? 1 : 0,
                    ':is_sub'    => 0,
                ]);
            }

            foreach ($subs as $pu) {
                $ins->execute([
                    ':uuid'      => self::generateUuid(),
                    ':org_id'    => $organizationId,
                    ':tourn_id'  => (int) $existing['tournament_id'],
                    ':match_id'  => $matchId,
                    ':team_id'   => $teamId,
                    ':player_id' => $playerIdMap[$pu],
                    ':order_no'  => null,
                    ':is_xi'     => 0,
                    ':is_c'      => 0,
                    ':is_vc'     => 0,
                    ':is_wk'     => 0,
                    ':is_sub'    => 1,
                ]);
            }

            if ($ownsTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Failed saving Playing XI', ['match_uuid' => $matchUuid, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Could not save Playing XI.', 'status_code' => 500];
        }

        self::audit($organizationId, $actorUserId, 'match.playing_xi_saved', 'match', $matchId, [
            'team_id'          => $teamId,
            'playing_xi_count' => count($xi),
            'sub_count'        => count($subs),
        ]);

        return [
            'ok'          => true,
            'message'     => sprintf('Saved %d Playing XI and %d substitute player(s).', count($xi), count($subs)),
            'status_code' => 200,
        ];
    }

    /**
     * Generate League or Knockout fixtures safely inside a transaction.
     * NEVER alters completed/live/abandoned matches and NEVER inserts duplicates.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, summary?: array<string, mixed>}
     */
    public function generateFixtures(int $organizationId, array $input, int $actorUserId): array
    {
        $tournUuid = trim((string) ($input['tournament_uuid'] ?? ''));
        $tournament = $this->tournaments->findByUuid($organizationId, $tournUuid);
        if (!$tournament) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }

        $tournamentId = (int) $tournament['id'];
        $mode = trim((string) ($input['mode'] ?? FixtureGenerator::MODE_LEAGUE_SINGLE));
        if (!array_key_exists($mode, FixtureGenerator::ALLOWED_MODES)) {
            return ['ok' => false, 'message' => 'Invalid fixture generation format.', 'status_code' => 422];
        }

        $stageId = null;
        $stageUuid = trim((string) ($input['stage_uuid'] ?? ''));
        if ($stageUuid !== '') {
            $stage = $this->tournaments->findStageByUuid($organizationId, $tournamentId, $stageUuid);
            if (!$stage) {
                return ['ok' => false, 'message' => 'Selected stage does not belong to this tournament.', 'status_code' => 422];
            }
            $stageId = (int) $stage['id'];
        }

        $groupId = null;
        $groupUuid = trim((string) ($input['group_uuid'] ?? ''));
        if ($groupUuid !== '') {
            $group = $this->tournaments->findGroupByUuid($organizationId, $tournamentId, $groupUuid);
            if (!$group) {
                return ['ok' => false, 'message' => 'Selected group does not belong to this tournament.', 'status_code' => 422];
            }
            $groupId = (int) $group['id'];
        }

        $venueIds = [];
        $rawVenueUuids = $input['venue_uuids'] ?? [];
        if (is_string($rawVenueUuids) && trim($rawVenueUuids) !== '') {
            $rawVenueUuids = [trim($rawVenueUuids)];
        }
        if (is_array($rawVenueUuids)) {
            foreach ($rawVenueUuids as $vu) {
                $vuClean = trim((string) $vu);
                if ($vuClean !== '') {
                    $v = $this->venues->findByUuid($organizationId, $vuClean);
                    if (!$v) {
                        return ['ok' => false, 'message' => 'One of the selected venues does not belong to your organization.', 'status_code' => 422];
                    }
                    $venueIds[] = (int) $v['id'];
                }
            }
        }

        $teams = $this->matches->listFixtureCandidates($organizationId, $tournamentId, $groupId);
        if (count($teams) < 2) {
            return ['ok' => false, 'message' => 'At least 2 registered teams are required to generate fixtures.', 'status_code' => 422];
        }

        $overs = filter_var($input['overs_per_innings'] ?? $tournament['overs_per_innings'], FILTER_VALIDATE_INT);
        $overs = ($overs !== false && $overs >= 1 && $overs <= 90) ? $overs : (int) $tournament['overs_per_innings'];
        $bpo = max(4, min(8, (int) ($tournament['balls_per_over'] ?? 6)));
        $maxLegalBalls = $overs * $bpo;

        $isDouble = $mode === FixtureGenerator::MODE_LEAGUE_DOUBLE;
        $generated = $mode === FixtureGenerator::MODE_KNOCKOUT
            ? FixtureGenerator::generateKnockout($teams, $tournamentId, $stageId, $groupId)
            : FixtureGenerator::generateLeague($teams, $isDouble, $tournamentId, $stageId, $groupId);

        $existingMatches = $this->matches->listExistingMatchesForDedup($organizationId, $tournamentId, $stageId, $groupId);
        $deduped = FixtureGenerator::filterDuplicates($generated['matches'], $existingMatches, $isDouble);

        $startDate = trim((string) ($input['start_date'] ?? ($tournament['start_date'] ?? '')));
        $startTime = trim((string) ($input['start_time'] ?? '09:30'));
        $perDay = max(1, min(12, (int) ($input['matches_per_day'] ?? 2)));
        $interval = max(1, min(14, (int) ($input['days_interval'] ?? 1)));

        $scheduled = FixtureGenerator::assignSchedule(
            $deduped['to_create'],
            $startDate !== '' ? $startDate : null,
            $startTime,
            $perDay,
            $interval,
            $venueIds,
            app_tz()
        );

        $pdo = Database::connection();
        $createdCount = 0;
        $nextMatchNo = $this->matches->nextMatchNumber($organizationId, $tournamentId);

        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $ins = $pdo->prepare(
                'INSERT INTO matches (
                    uuid, organization_id, tournament_id, stage_id, group_id, venue_id,
                    match_number, fixture_round, title, fixture_key, team_a_id, team_b_id,
                    scheduled_at_utc, overs_per_innings, balls_per_over, max_legal_balls_per_innings,
                    status, visibility, created_by_user_id
                ) VALUES (
                    :uuid, :org_id, :tourn_id, :stage_id, :group_id, :venue_id,
                    :match_number, :fixture_round, :title, :fixture_key, :team_a_id, :team_b_id,
                    :scheduled_at_utc, :overs, :bpo, :max_balls,
                    \'scheduled\', \'public\', :creator
                )'
            );

            foreach ($scheduled as $fx) {
                $ins->execute([
                    ':uuid'             => self::generateUuid(),
                    ':org_id'           => $organizationId,
                    ':tourn_id'         => $tournamentId,
                    ':stage_id'         => $stageId,
                    ':group_id'         => $groupId,
                    ':venue_id'         => $fx['venue_id'],
                    ':match_number'     => $nextMatchNo++,
                    ':fixture_round'    => (int) $fx['round'],
                    ':title'            => mb_substr((string) $fx['title'], 0, 180),
                    ':fixture_key'      => mb_substr((string) $fx['fixture_key'], 0, 120),
                    ':team_a_id'        => (int) $fx['team_a_id'],
                    ':team_b_id'        => (int) $fx['team_b_id'],
                    ':scheduled_at_utc' => $fx['scheduled_at_utc'],
                    ':overs'            => $overs,
                    ':bpo'              => $bpo,
                    ':max_balls'        => $maxLegalBalls,
                    ':creator'          => $actorUserId > 0 ? $actorUserId : null,
                ]);
                $createdCount++;
            }

            // Persist BYE metadata cleanly inside existing tournaments.rules_json
            $rules = json_decode((string) ($tournament['rules_json'] ?? '{}'), true);
            if (!is_array($rules)) {
                $rules = [];
            }
            $metaKey = sprintf('m:%s|s:%d|g:%d', $mode, $stageId ?? 0, $groupId ?? 0);
            $fixtureMeta = is_array($rules['fixture_metadata'] ?? null) ? $rules['fixture_metadata'] : [];
            $fixtureMeta[$metaKey] = [
                'mode'         => $mode,
                'stage_id'     => $stageId,
                'group_id'     => $groupId,
                'teams_count'  => count($teams),
                'rounds_total' => $generated['rounds_total'],
                'byes'         => $generated['byes'],
                'generated_at' => utc_now(),
            ];
            $rules['fixture_metadata'] = $fixtureMeta;

            $upd = $pdo->prepare('UPDATE tournaments SET rules_json = :rules WHERE organization_id = :org_id AND id = :id');
            $upd->execute([
                ':rules'  => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':org_id' => $organizationId,
                ':id'     => $tournamentId,
            ]);

            if ($ownsTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Fixture generation failed', ['tourn_id' => $tournamentId, 'error' => $e->getMessage()]);
            return ['ok' => false, 'message' => 'Fixture generation failed. No matches were modified.', 'status_code' => 500];
        }

        $byeCount = count($generated['byes']);
        self::audit($organizationId, $actorUserId, 'fixtures.generated', 'tournament', $tournamentId, [
            'mode'               => $mode,
            'created_count'      => $createdCount,
            'skipped_duplicates' => $deduped['skipped_duplicates'],
            'bye_count'          => $byeCount,
        ]);

        $msg = sprintf(
            'Generated %d fixture(s)%s%s.',
            $createdCount,
            $deduped['skipped_duplicates'] > 0 ? ", skipped {$deduped['skipped_duplicates']} duplicate(s)" : '',
            $byeCount > 0 ? ", assigned {$byeCount} BYE slot(s)" : ''
        );

        return [
            'ok'          => true,
            'message'     => $msg,
            'status_code' => $createdCount > 0 ? 201 : 200,
            'summary'     => [
                'mode'               => $mode,
                'created_count'      => $createdCount,
                'skipped_duplicates' => $deduped['skipped_duplicates'],
                'rounds_total'       => $generated['rounds_total'],
                'byes'               => $generated['byes'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, data?: array<string, mixed>}
     */
    private function resolveAndValidateMatchPayload(int $organizationId, array $input, ?array $existing): array
    {
        $errors = [];

        if ($existing !== null) {
            $tournament = $this->tournaments->findById($organizationId, (int) $existing['tournament_id']);
        } else {
            $tournUuid = trim((string) ($input['tournament_uuid'] ?? ''));
            $tournament = $tournUuid !== '' ? $this->tournaments->findByUuid($organizationId, $tournUuid) : null;
        }
        if (!$tournament) {
            $errors['tournament_uuid'][] = 'Please select a valid tournament in your organization.';
            return ['ok' => false, 'message' => 'Invalid tournament selection.', 'status_code' => 422, 'errors' => $errors];
        }
        $tournamentId = (int) $tournament['id'];

        $stageId = null;
        $stageUuid = trim((string) ($input['stage_uuid'] ?? ''));
        if ($stageUuid !== '') {
            $stage = $this->tournaments->findStageByUuid($organizationId, $tournamentId, $stageUuid);
            if (!$stage) {
                $errors['stage_uuid'][] = 'Selected stage does not belong to this tournament.';
            } else {
                $stageId = (int) $stage['id'];
            }
        }

        $groupId = null;
        $groupUuid = trim((string) ($input['group_uuid'] ?? ''));
        if ($groupUuid !== '') {
            $group = $this->tournaments->findGroupByUuid($organizationId, $tournamentId, $groupUuid);
            if (!$group) {
                $errors['group_uuid'][] = 'Selected group does not belong to this tournament.';
            } else {
                $groupId = (int) $group['id'];
            }
        }

        $teamAUuid = trim((string) ($input['team_a_uuid'] ?? ($existing['team_a_uuid'] ?? '')));
        $teamBUuid = trim((string) ($input['team_b_uuid'] ?? ($existing['team_b_uuid'] ?? '')));
        $teamA = $teamAUuid !== '' ? $this->tournaments->findTeamByUuid($organizationId, $teamAUuid) : null;
        $teamB = $teamBUuid !== '' ? $this->tournaments->findTeamByUuid($organizationId, $teamBUuid) : null;

        if (!$teamA) {
            $errors['team_a_uuid'][] = 'Please select a valid Team A from your organization.';
        } elseif (!$this->matches->isTeamRegisteredInTournament($organizationId, $tournamentId, (int) $teamA['id'])) {
            $errors['team_a_uuid'][] = 'Team A must be registered in the selected tournament.';
        }

        if (!$teamB) {
            $errors['team_b_uuid'][] = 'Please select a valid Team B from your organization.';
        } elseif (!$this->matches->isTeamRegisteredInTournament($organizationId, $tournamentId, (int) $teamB['id'])) {
            $errors['team_b_uuid'][] = 'Team B must be registered in the selected tournament.';
        }

        if ($teamA && $teamB && (int) $teamA['id'] === (int) $teamB['id']) {
            $errors['team_b_uuid'][] = 'Team A and Team B must be different teams.';
        }

        $venueId = null;
        $venueUuid = trim((string) ($input['venue_uuid'] ?? ''));
        if ($venueUuid !== '') {
            $venue = $this->venues->findByUuid($organizationId, $venueUuid);
            if (!$venue || (string) $venue['status'] === 'archived') {
                $errors['venue_uuid'][] = 'Please select an active venue in your organization.';
            } else {
                $venueId = (int) $venue['id'];
            }
        }

        $rawDateTime = trim((string) ($input['scheduled_at'] ?? ''));
        $scheduledUtc = null;
        if ($rawDateTime !== '') {
            $scheduledUtc = self::parseDateTimeToUtc($rawDateTime);
            if ($scheduledUtc === null) {
                $errors['scheduled_at'][] = 'Please provide a valid date and time.';
            }
        }

        $overs = filter_var($input['overs_per_innings'] ?? ($existing['overs_per_innings'] ?? $tournament['overs_per_innings']), FILTER_VALIDATE_INT);
        if ($overs === false || $overs < 1 || $overs > 90) {
            $errors['overs_per_innings'][] = 'Overs must be between 1 and 90.';
        }

        $bpo = filter_var($input['balls_per_over'] ?? ($existing['balls_per_over'] ?? ($tournament['balls_per_over'] ?? 6)), FILTER_VALIDATE_INT);
        if ($bpo === false || $bpo < 4 || $bpo > 8) {
            $errors['balls_per_over'][] = 'Balls per over must be between 4 and 8.';
        }

        $status = trim((string) ($input['status'] ?? ($existing['status'] ?? 'scheduled')));
        if (!self::isValidStatus($status)) {
            $errors['status'][] = 'Please select a valid match status.';
        }

        $visibility = trim((string) ($input['visibility'] ?? ($existing['visibility'] ?? 'public')));
        if (!array_key_exists($visibility, self::ALLOWED_VISIBILITIES)) {
            $visibility = 'public';
        }

        $matchNumberRaw = trim((string) ($input['match_number'] ?? ''));
        $matchNumber = ($matchNumberRaw !== '' && ctype_digit($matchNumberRaw) && (int) $matchNumberRaw > 0) ? (int) $matchNumberRaw : null;

        $roundRaw = trim((string) ($input['fixture_round'] ?? ''));
        $round = ($roundRaw !== '' && ctype_digit($roundRaw) && (int) $roundRaw > 0) ? (int) $roundRaw : null;

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted match fields.', 'status_code' => 422, 'errors' => $errors];
        }

        $title = self::nullIfEmpty((string) ($input['title'] ?? ''), 180);
        if ($title === null && $teamA && $teamB) {
            $title = mb_substr($teamA['short_name'] . ' vs ' . $teamB['short_name'], 0, 180);
        }

        return [
            'ok'          => true,
            'message'     => 'Valid match data.',
            'status_code' => 200,
            'errors'      => [],
            'data'        => [
                'tournament_id'               => $tournamentId,
                'stage_id'                    => $stageId,
                'group_id'                    => $groupId,
                'venue_id'                    => $venueId,
                'match_number'                => $matchNumber,
                'fixture_round'               => $round,
                'title'                       => $title,
                'team_a_id'                   => (int) $teamA['id'],
                'team_b_id'                   => (int) $teamB['id'],
                'scheduled_at_utc'            => $scheduledUtc,
                'overs_per_innings'           => (int) $overs,
                'balls_per_over'              => (int) $bpo,
                'max_legal_balls_per_innings' => ((int) $overs) * ((int) $bpo),
                'status'                      => $status,
                'status_notes'                => self::nullIfEmpty((string) ($input['status_notes'] ?? ''), 255),
                'visibility'                  => $visibility,
            ],
        ];
    }

    /** @param array<string, mixed> $input */
    private function applyInlineOfficials(PDO $pdo, int $organizationId, int $matchId, array $input): void
    {
        $map = [
            'primary_scorer_uuid'    => 'primary_scorer',
            'assistant_scorer_uuid'  => 'assistant_scorer',
            'match_manager_uuid'     => 'match_manager',
            'umpire_1_uuid'          => 'on_field_umpire_1',
        ];
        $ins = $pdo->prepare(
            'INSERT INTO match_officials (uuid, organization_id, match_id, user_id, official_role, official_name, phone)
             VALUES (:uuid, :org_id, :match_id, :user_id, :role, :name, :phone)'
        );
        foreach ($map as $field => $role) {
            $userUuid = trim((string) ($input[$field] ?? ''));
            if ($userUuid === '') {
                continue;
            }
            $member = $this->matches->findActiveOrgMemberByUserUuid($organizationId, $userUuid);
            if (!$member) {
                continue;
            }
            $ins->execute([
                ':uuid'     => self::generateUuid(),
                ':org_id'   => $organizationId,
                ':match_id' => $matchId,
                ':user_id'  => (int) $member['user_id'],
                ':role'     => $role,
                ':name'     => mb_substr((string) $member['full_name'], 0, 150),
                ':phone'    => !empty($member['phone']) ? mb_substr((string) $member['phone'], 0, 30) : null,
            ]);
        }
    }

    private function upsertPendingInnings(
        PDO $pdo,
        int $organizationId,
        int $tournamentId,
        int $matchId,
        int $inningsNumber,
        int $battingTeamId,
        int $bowlingTeamId,
        int $maxLegalBalls
    ): void {
        $chk = $pdo->prepare(
            'SELECT id, status FROM match_innings
             WHERE organization_id = :org_id AND match_id = :match_id AND innings_number = :num LIMIT 1'
        );
        $chk->execute([':org_id' => $organizationId, ':match_id' => $matchId, ':num' => $inningsNumber]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);

        if (is_array($row)) {
            if ((string) $row['status'] === 'pending') {
                $upd = $pdo->prepare(
                    'UPDATE match_innings
                     SET batting_team_id = :bat, bowling_team_id = :bowl, max_legal_balls = :max_balls
                     WHERE organization_id = :org_id AND id = :id'
                );
                $upd->execute([
                    ':bat'       => $battingTeamId,
                    ':bowl'      => $bowlingTeamId,
                    ':max_balls' => $maxLegalBalls,
                    ':org_id'    => $organizationId,
                    ':id'        => (int) $row['id'],
                ]);
            }
            return;
        }

        $ins = $pdo->prepare(
            'INSERT INTO match_innings (uuid, organization_id, tournament_id, match_id, innings_number, is_super_over, batting_team_id, bowling_team_id, max_legal_balls, status)
             VALUES (:uuid, :org_id, :tourn_id, :match_id, :num, 0, :bat, :bowl, :max_balls, \'pending\')'
        );
        $ins->execute([
            ':uuid'      => self::generateUuid(),
            ':org_id'    => $organizationId,
            ':tourn_id'  => $tournamentId,
            ':match_id'  => $matchId,
            ':num'       => $inningsNumber,
            ':bat'       => $battingTeamId,
            ':bowl'      => $bowlingTeamId,
            ':max_balls' => $maxLegalBalls,
        ]);
    }

    private static function nullIfEmpty(string $val, int $max): ?string
    {
        $trimmed = trim($val);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }

    private static function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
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
}
