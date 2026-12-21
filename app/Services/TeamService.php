<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Validator;
use App\Repositories\PlayerRepository;
use App\Repositories\TeamRepository;
use App\Repositories\TournamentRepository;
use PDO;

/**
 * Multi-Tenant Team, Squad & Tournament Registration Service.
 *
 * Guarantees:
 * - Strict organization_id scoping on every query and mutation.
 * - Preserves historical team_players rows (removal sets status = 'released').
 * - NEVER alters historical match_players (Playing XI of completed matches).
 */
final class TeamService
{
    public const ALLOWED_STATUSES = [
        'active'   => 'Active',
        'inactive' => 'Inactive',
        'archived' => 'Archived',
    ];

    private TeamRepository $teams;
    private PlayerRepository $players;
    private TournamentRepository $tournaments;

    public function __construct(
        ?TeamRepository $teams = null,
        ?PlayerRepository $players = null,
        ?TournamentRepository $tournaments = null
    ) {
        $this->teams = $teams ?? new TeamRepository();
        $this->players = $players ?? new PlayerRepository();
        $this->tournaments = $tournaments ?? new TournamentRepository();
    }

    public function repository(): TeamRepository
    {
        return $this->teams;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, data?: array<string, mixed>}
     */
    public function validateTeamInput(array $input): array
    {
        $validator = new Validator();
        $validator->validate($input, [
            'name'          => 'required|string|min:2|max:150',
            'short_name'    => 'required|string|min:2|max:16',
            'city'          => 'string|max:100',
            'manager_name'  => 'string|max:120',
            'manager_phone' => 'string|max:30',
        ]);
        $errors = $validator->errors();

        $color = trim((string) ($input['primary_color'] ?? '#0B1F4D'));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $errors['primary_color'][] = 'Primary color must be a valid hex code (e.g. #0B1F4D).';
        }

        $status = trim((string) ($input['status'] ?? 'active'));
        if (!array_key_exists($status, self::ALLOWED_STATUSES)) {
            $status = 'active';
        }

        $phone = trim((string) ($input['manager_phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors['manager_phone'][] = 'Please enter a valid phone number.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted team fields.', 'status_code' => 422, 'errors' => $errors];
        }

        return [
            'ok'          => true,
            'message'     => 'Valid team data.',
            'status_code' => 200,
            'errors'      => [],
            'data'        => [
                'name'          => trim((string) $input['name']),
                'short_name'    => strtoupper(trim((string) $input['short_name'])),
                'city'          => self::nullIfEmpty((string) ($input['city'] ?? ''), 100),
                'primary_color' => strtoupper($color),
                'manager_name'  => self::nullIfEmpty((string) ($input['manager_name'] ?? ''), 120),
                'manager_phone' => self::nullIfEmpty($phone, 30),
                'status'        => $status,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, team?: array<string, mixed>}
     */
    public function create(int $organizationId, array $input, int $actorUserId): array
    {
        $checked = $this->validateTeamInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        if ($this->teams->nameExists($organizationId, $d['name'])) {
            return [
                'ok'          => false,
                'message'     => 'A team with this name already exists in your organization.',
                'status_code' => 422,
                'errors'      => ['name' => ['Duplicate team name in this organization.']],
            ];
        }

        $uuid = AuthService::generateUuidV4();
        $now = utc_now();
        $stmt = Database::connection()->prepare(
            'INSERT INTO teams (uuid, organization_id, name, short_name, city, primary_color, manager_name, manager_phone, status, created_at, updated_at)
             VALUES (:uuid, :org_id, :name, :short_name, :city, :color, :mgr_name, :mgr_phone, :status, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':uuid'       => $uuid,
            ':org_id'     => $organizationId,
            ':name'       => $d['name'],
            ':short_name' => $d['short_name'],
            ':city'       => $d['city'],
            ':color'      => $d['primary_color'],
            ':mgr_name'   => $d['manager_name'],
            ':mgr_phone'  => $d['manager_phone'],
            ':status'     => $d['status'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $teamId = (int) Database::connection()->lastInsertId();
        Logger::audit('team.created', 'teams', $teamId, null, ['name' => $d['name'], 'short_name' => $d['short_name']], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => "Team '{$d['name']}' created successfully.",
            'status_code' => 201,
            'errors'      => [],
            'team'        => $this->teams->findById($organizationId, $teamId) ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, team?: array<string, mixed>}
     */
    public function update(int $organizationId, string $teamUuid, array $input, int $actorUserId): array
    {
        $existing = $this->teams->findByUuid($organizationId, $teamUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404, 'errors' => []];
        }

        $checked = $this->validateTeamInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        if ($this->teams->nameExists($organizationId, $d['name'], (int) $existing['id'])) {
            return [
                'ok'          => false,
                'message'     => 'Another team in your organization already uses that name.',
                'status_code' => 422,
                'errors'      => ['name' => ['Duplicate team name in this organization.']],
            ];
        }

        Database::connection()->prepare(
            'UPDATE teams
             SET name = :name, short_name = :short_name, city = :city, primary_color = :color,
                 manager_name = :mgr_name, manager_phone = :mgr_phone, status = :status, updated_at = :now
             WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':name'       => $d['name'],
            ':short_name' => $d['short_name'],
            ':city'       => $d['city'],
            ':color'      => $d['primary_color'],
            ':mgr_name'   => $d['manager_name'],
            ':mgr_phone'  => $d['manager_phone'],
            ':status'     => $d['status'],
            ':now'        => utc_now(),
            ':org_id'     => $organizationId,
            ':id'         => (int) $existing['id'],
        ]);

        Logger::audit('team.updated', 'teams', (int) $existing['id'], ['name' => $existing['name']], ['name' => $d['name']], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => 'Team details updated successfully.',
            'status_code' => 200,
            'errors'      => [],
            'team'        => $this->teams->findById($organizationId, (int) $existing['id']) ?? [],
        ];
    }

    /**
     * Delete team ONLY if it has zero historical squads/tournaments/matches;
     * otherwise safely archive to preserve historical records.
     *
     * @return array{ok: bool, message: string, status_code: int, action?: string}
     */
    public function deleteOrArchive(int $organizationId, string $teamUuid, int $actorUserId): array
    {
        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        if (!$team) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404];
        }
        $teamId = (int) $team['id'];

        if ($this->teams->hasDependencies($organizationId, $teamId)) {
            Database::connection()->prepare(
                'UPDATE teams SET status = \'archived\', updated_at = :now WHERE organization_id = :org_id AND id = :id'
            )->execute([':now' => utc_now(), ':org_id' => $organizationId, ':id' => $teamId]);

            Logger::audit('team.archived', 'teams', $teamId, ['status' => $team['status']], ['status' => 'archived'], $organizationId, $actorUserId);
            return [
                'ok'          => true,
                'message'     => 'Team archived to preserve historical squad, tournament, and match records.',
                'status_code' => 200,
                'action'      => 'archived',
            ];
        }

        Database::connection()->prepare('DELETE FROM teams WHERE organization_id = :org_id AND id = :id')
            ->execute([':org_id' => $organizationId, ':id' => $teamId]);

        Logger::audit('team.deleted', 'teams', $teamId, ['name' => $team['name']], null, $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Team deleted permanently.', 'status_code' => 200, 'action' => 'deleted'];
    }

    /**
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, path?: string}
     */
    public function uploadLogo(int $organizationId, string $teamUuid, array $file, int $actorUserId): array
    {
        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        if (!$team) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404];
        }

        $uploaded = MediaUploadHelper::uploadImage(
            $organizationId,
            $actorUserId,
            $file,
            'team-logos',
            'team_logo',
            'team-' . $team['id'],
            2 * 1024 * 1024
        );
        if (!$uploaded['ok']) {
            return $uploaded;
        }

        Database::connection()->prepare(
            'UPDATE teams SET logo_media_id = :mid, updated_at = :now WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':mid'    => $uploaded['media_id'],
            ':now'    => utc_now(),
            ':org_id' => $organizationId,
            ':id'     => (int) $team['id'],
        ]);

        Logger::audit('team.logo_uploaded', 'teams', (int) $team['id'], null, ['path' => $uploaded['public_path']], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Team logo uploaded successfully.', 'status_code' => 200, 'path' => $uploaded['public_path']];
    }

    /**
     * Register an organization team into a same-organization tournament.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function registerInTournament(int $organizationId, string $teamUuid, string $tournamentUuid, int $actorUserId): array
    {
        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        if (!$team) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404];
        }
        $tourn = $this->tournaments->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        if ((string) $tourn['status'] === 'archived') {
            return ['ok' => false, 'message' => 'Cannot register teams into an archived tournament.', 'status_code' => 422];
        }

        $pdo = Database::connection();
        $dup = $pdo->prepare(
            'SELECT 1 FROM tournament_teams WHERE organization_id = :org_id AND tournament_id = :tid AND team_id = :team_id LIMIT 1'
        );
        $dup->execute([':org_id' => $organizationId, ':tid' => (int) $tourn['id'], ':team_id' => (int) $team['id']]);
        if ($dup->fetchColumn() !== false) {
            return ['ok' => false, 'message' => 'Team is already registered in this tournament.', 'status_code' => 422];
        }

        if ($this->tournaments->countTournamentTeams($organizationId, (int) $tourn['id']) >= (int) $tourn['max_teams']) {
            return ['ok' => false, 'message' => 'Tournament has reached its maximum team limit.', 'status_code' => 422];
        }

        $pdo->prepare(
            'INSERT INTO tournament_teams (uuid, organization_id, tournament_id, team_id, status, created_at, updated_at)
             VALUES (:uuid, :org_id, :tid, :team_id, \'registered\', :created_at, :updated_at)'
        )->execute([
            ':uuid'       => AuthService::generateUuidV4(),
            ':org_id'     => $organizationId,
            ':tid'        => (int) $tourn['id'],
            ':team_id'    => (int) $team['id'],
            ':created_at' => utc_now(),
            ':updated_at' => utc_now(),
        ]);

        Logger::audit('team.tournament_registered', 'tournament_teams', (int) $tourn['id'], null, [
            'team_uuid'       => $teamUuid,
            'tournament_uuid' => $tournamentUuid,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Team '{$team['name']}' registered in '{$tourn['name']}'.", 'status_code' => 201];
    }

    /**
     * Add an organization player to a team squad (club roster or tournament squad).
     * Re-activates a historical 'released' row cleanly if the player rejoins the same team.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function addPlayerToSquad(
        int $organizationId,
        string $teamUuid,
        string $playerUuid,
        int $actorUserId,
        ?string $tournamentUuid = null,
        ?int $jerseyNumber = null,
        bool $isWicketKeeper = false
    ): array {
        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        if (!$team) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404];
        }
        $player = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$player) {
            return ['ok' => false, 'message' => 'Player not found in your organization.', 'status_code' => 404];
        }

        $tournamentId = null;
        if ($tournamentUuid !== null && trim($tournamentUuid) !== '') {
            $tourn = $this->tournaments->findByUuid($organizationId, trim($tournamentUuid));
            if (!$tourn) {
                return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
            }
            $tournamentId = (int) $tourn['id'];
            // Verify team is entered in that tournament to satisfy composite FK
            $chk = Database::connection()->prepare(
                'SELECT 1 FROM tournament_teams WHERE organization_id = :org_id AND tournament_id = :tid AND team_id = :team_id LIMIT 1'
            );
            $chk->execute([':org_id' => $organizationId, ':tid' => $tournamentId, ':team_id' => (int) $team['id']]);
            if ($chk->fetchColumn() === false) {
                return ['ok' => false, 'message' => 'Register the team in this tournament before adding tournament squad players.', 'status_code' => 422];
            }
        }

        $scopeId = $tournamentId ?? 0;
        $safeJersey = ($jerseyNumber !== null && $jerseyNumber >= 0 && $jerseyNumber <= 999) ? $jerseyNumber : null;
        $pdo = Database::connection();

        $existing = $pdo->prepare(
            'SELECT id, status FROM team_players
             WHERE organization_id = :org_id
               AND tournament_scope_id = :scope_id
               AND team_id = :team_id
               AND player_id = :player_id
             LIMIT 1'
        );
        $existing->execute([
            ':org_id'    => $organizationId,
            ':scope_id'  => $scopeId,
            ':team_id'   => (int) $team['id'],
            ':player_id' => (int) $player['id'],
        ]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);

        if (is_array($row)) {
            if ((string) $row['status'] === 'active') {
                return ['ok' => false, 'message' => 'Player is already active in this squad.', 'status_code' => 422];
            }
            // Reactivate historical row instead of creating a duplicate
            $pdo->prepare(
                'UPDATE team_players
                 SET status = \'active\', jersey_number = COALESCE(:jersey, jersey_number), is_wicket_keeper = :wk, updated_at = :now
                 WHERE organization_id = :org_id AND id = :id'
            )->execute([
                ':jersey' => $safeJersey,
                ':wk'     => $isWicketKeeper ? 1 : 0,
                ':now'    => utc_now(),
                ':org_id' => $organizationId,
                ':id'     => (int) $row['id'],
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO team_players (uuid, organization_id, tournament_id, team_id, player_id, is_captain, is_vice_captain, is_wicket_keeper, jersey_number, status, created_at, updated_at)
                 VALUES (:uuid, :org_id, :tourn_id, :team_id, :player_id, 0, 0, :wk, :jersey, \'active\', :created_at, :updated_at)'
            )->execute([
                ':uuid'       => AuthService::generateUuidV4(),
                ':org_id'     => $organizationId,
                ':tourn_id'   => $tournamentId,
                ':team_id'    => (int) $team['id'],
                ':player_id'  => (int) $player['id'],
                ':wk'         => $isWicketKeeper ? 1 : 0,
                ':jersey'     => $safeJersey,
                ':created_at' => utc_now(),
                ':updated_at' => utc_now(),
            ]);
        }

        Logger::audit('team.player_added', 'team_players', (int) $team['id'], null, [
            'player_uuid'   => $playerUuid,
            'tournament_id' => $tournamentId,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Player '{$player['full_name']}' added to {$team['name']} squad.", 'status_code' => 200];
    }

    /**
     * Remove player from active squad WITHOUT deleting historical membership
     * and WITHOUT touching match_players (completed match Playing XI).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function removePlayerFromSquad(
        int $organizationId,
        string $teamUuid,
        string $playerUuid,
        int $actorUserId,
        ?string $tournamentUuid = null
    ): array {
        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        $player = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$team || !$player) {
            return ['ok' => false, 'message' => 'Team or player not found in your organization.', 'status_code' => 404];
        }

        $scopeId = 0;
        if ($tournamentUuid !== null && trim($tournamentUuid) !== '') {
            $tourn = $this->tournaments->findByUuid($organizationId, trim($tournamentUuid));
            if (!$tourn) {
                return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
            }
            $scopeId = (int) $tourn['id'];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE team_players
             SET status = \'released\', is_captain = 0, is_vice_captain = 0, updated_at = :now
             WHERE organization_id = :org_id
               AND tournament_scope_id = :scope_id
               AND team_id = :team_id
               AND player_id = :player_id
               AND status = \'active\''
        );
        $stmt->execute([
            ':now'       => utc_now(),
            ':org_id'    => $organizationId,
            ':scope_id'  => $scopeId,
            ':team_id'   => (int) $team['id'],
            ':player_id' => (int) $player['id'],
        ]);

        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Player is not currently active in this squad.', 'status_code' => 404];
        }

        Logger::audit('team.player_released', 'team_players', (int) $team['id'], null, [
            'player_uuid' => $playerUuid,
            'scope_id'    => $scopeId,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Player removed from active squad. Historical membership and past match Playing XI remain intact.", 'status_code' => 200];
    }

    /**
     * Atomically set Captain or Vice-Captain for a squad (never mutates completed match Playing XI).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function setSquadLeadership(
        int $organizationId,
        string $teamUuid,
        string $playerUuid,
        string $role,
        int $actorUserId,
        ?string $tournamentUuid = null
    ): array {
        if (!in_array($role, ['captain', 'vice_captain'], true)) {
            return ['ok' => false, 'message' => 'Invalid leadership role.', 'status_code' => 422];
        }

        $team = $this->teams->findByUuid($organizationId, $teamUuid);
        $player = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$team || !$player) {
            return ['ok' => false, 'message' => 'Team or player not found in your organization.', 'status_code' => 404];
        }

        $scopeId = 0;
        if ($tournamentUuid !== null && trim($tournamentUuid) !== '') {
            $tourn = $this->tournaments->findByUuid($organizationId, trim($tournamentUuid));
            if (!$tourn) {
                return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
            }
            $scopeId = (int) $tourn['id'];
        }

        $pdo = Database::connection();
        $chk = $pdo->prepare(
            'SELECT id FROM team_players
             WHERE organization_id = :org_id AND tournament_scope_id = :scope_id
               AND team_id = :team_id AND player_id = :player_id AND status = \'active\' LIMIT 1'
        );
        $chk->execute([
            ':org_id'    => $organizationId,
            ':scope_id'  => $scopeId,
            ':team_id'   => (int) $team['id'],
            ':player_id' => (int) $player['id'],
        ]);
        $membershipId = $chk->fetchColumn();
        if ($membershipId === false) {
            return ['ok' => false, 'message' => 'Player must be an active member of this squad.', 'status_code' => 422];
        }

        $teamId = (int) $team['id'];
        Database::transaction(static function (PDO $tx) use ($organizationId, $scopeId, $teamId, $membershipId, $role): void {
            $now = utc_now();
            if ($role === 'captain') {
                $tx->prepare('UPDATE team_players SET is_captain = 0, updated_at = :now WHERE organization_id = :org_id AND tournament_scope_id = :scope_id AND team_id = :team_id')
                   ->execute([':now' => $now, ':org_id' => $organizationId, ':scope_id' => $scopeId, ':team_id' => $teamId]);
                $tx->prepare('UPDATE team_players SET is_captain = 1, is_vice_captain = 0, updated_at = :now WHERE organization_id = :org_id AND id = :id')
                   ->execute([':now' => $now, ':org_id' => $organizationId, ':id' => (int) $membershipId]);
            } else {
                $tx->prepare('UPDATE team_players SET is_vice_captain = 0, updated_at = :now WHERE organization_id = :org_id AND tournament_scope_id = :scope_id AND team_id = :team_id')
                   ->execute([':now' => $now, ':org_id' => $organizationId, ':scope_id' => $scopeId, ':team_id' => $teamId]);
                $tx->prepare('UPDATE team_players SET is_vice_captain = 1, is_captain = 0, updated_at = :now WHERE organization_id = :org_id AND id = :id')
                   ->execute([':now' => $now, ':org_id' => $organizationId, ':id' => (int) $membershipId]);
            }
        });

        $label = $role === 'captain' ? 'Captain' : 'Vice Captain';
        Logger::audit("team.{$role}_changed", 'team_players', $teamId, null, [
            'player_uuid' => $playerUuid,
            'scope_id'    => $scopeId,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "{$player['full_name']} assigned as {$label}.", 'status_code' => 200];
    }

    private static function nullIfEmpty(string $val, int $max): ?string
    {
        $trimmed = trim($val);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }
}
