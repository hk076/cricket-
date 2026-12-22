<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Validator;
use App\Repositories\PlayerRepository;

/**
 * Multi-Tenant Player Registry & CSV Import Service.
 *
 * Prevents duplicate player identities inside an organization, preserves
 * historical squad memberships, validates CSV imports strictly, and blocks
 * spreadsheet formula prefixes.
 */
final class PlayerService
{
    public const ALLOWED_BATTING_STYLES = [
        'right_hand' => 'Right-Hand Bat',
        'left_hand'  => 'Left-Hand Bat',
        'unknown'    => 'Unspecified',
    ];

    public const ALLOWED_ROLES = [
        'batter'        => 'Batter',
        'bowler'        => 'Bowler',
        'all_rounder'   => 'All-Rounder',
        'wicket_keeper' => 'Wicket-Keeper',
    ];

    public const ALLOWED_STATUSES = [
        'active'   => 'Active',
        'inactive' => 'Inactive',
        'archived' => 'Archived',
    ];

    public const MAX_CSV_BYTES = 1024 * 1024;
    public const MAX_CSV_ROWS = 500;

    private PlayerRepository $players;

    public function __construct(?PlayerRepository $players = null)
    {
        $this->players = $players ?? new PlayerRepository();
    }

    public function repository(): PlayerRepository
    {
        return $this->players;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, data?: array<string, mixed>}
     */
    public function validatePlayerInput(array $input): array
    {
        $validator = new Validator();
        $validator->validate($input, [
            'full_name'     => 'required|string|min:2|max:150',
            'display_name'  => 'string|max:80',
            'bowling_style' => 'string|max:80',
            'phone'         => 'string|max:30',
            'city'          => 'string|max:100',
            'email'         => 'email|max:191',
        ]);
        $errors = $validator->errors();

        $battingStyle = strtolower(trim((string) ($input['batting_style'] ?? 'unknown')));
        if (!array_key_exists($battingStyle, self::ALLOWED_BATTING_STYLES)) {
            $errors['batting_style'][] = 'Please select a valid batting style.';
        }

        $role = strtolower(trim((string) ($input['player_role'] ?? 'all_rounder')));
        if (!array_key_exists($role, self::ALLOWED_ROLES)) {
            $errors['player_role'][] = 'Please select a valid playing role.';
        }

        $status = strtolower(trim((string) ($input['status'] ?? 'active')));
        if (!array_key_exists($status, self::ALLOWED_STATUSES)) {
            $status = 'active';
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors['phone'][] = 'Please enter a valid phone number.';
        }

        $jerseyRaw = trim((string) ($input['jersey_number'] ?? ''));
        $jersey = null;
        if ($jerseyRaw !== '') {
            if (!ctype_digit($jerseyRaw) || (int) $jerseyRaw > 999) {
                $errors['jersey_number'][] = 'Jersey number must be between 0 and 999.';
            } else {
                $jersey = (int) $jerseyRaw;
            }
        }

        $dobRaw = trim((string) ($input['date_of_birth'] ?? ''));
        $dob = null;
        if ($dobRaw !== '') {
            $dob = TournamentService::normalizeDate($dobRaw);
            if ($dob === null) {
                $errors['date_of_birth'][] = 'Date of birth must be in YYYY-MM-DD format.';
            }
        }

        $fullName = self::sanitizeCsvFormula(trim((string) ($input['full_name'] ?? '')));
        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors['full_name'][] = 'Player name must be at least 2 characters.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted player fields.', 'status_code' => 422, 'errors' => $errors];
        }

        return [
            'ok'          => true,
            'message'     => 'Valid player data.',
            'status_code' => 200,
            'errors'      => [],
            'data'        => [
                'full_name'     => mb_substr($fullName, 0, 150),
                'display_name'  => self::nullIfEmpty(self::sanitizeCsvFormula((string) ($input['display_name'] ?? '')), 80),
                'date_of_birth' => $dob,
                'jersey_number' => $jersey,
                'batting_style' => $battingStyle,
                'bowling_style' => self::nullIfEmpty(self::sanitizeCsvFormula((string) ($input['bowling_style'] ?? '')), 80),
                'player_role'   => $role,
                'phone'         => self::nullIfEmpty($phone, 30),
                'city'          => self::nullIfEmpty(self::sanitizeCsvFormula((string) ($input['city'] ?? '')), 100),
                'email'         => self::nullIfEmpty((string) ($input['email'] ?? ''), 191),
                'status'        => $status,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, player?: array<string, mixed>, duplicate?: bool}
     */
    public function create(int $organizationId, array $input, int $actorUserId): array
    {
        $checked = $this->validatePlayerInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        $dup = $this->players->findDuplicate($organizationId, $d['full_name'], $d['phone'], $d['city']);
        if ($dup !== null) {
            return [
                'ok'          => false,
                'message'     => "A matching player ('{$dup['full_name']}') already exists in your organization.",
                'status_code' => 422,
                'errors'      => ['full_name' => ['Duplicate player identity detected inside this organization.']],
                'duplicate'   => true,
                'player'      => $dup,
            ];
        }

        $uuid = AuthService::generateUuidV4();
        $now = utc_now();
        $stmt = Database::connection()->prepare(
            'INSERT INTO players (uuid, organization_id, full_name, display_name, date_of_birth, jersey_number, batting_style, bowling_style, player_role, phone, city, email, status, created_at, updated_at)
             VALUES (:uuid, :org_id, :full_name, :display_name, :dob, :jersey, :bat, :bowl, :role, :phone, :city, :email, :status, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':uuid'         => $uuid,
            ':org_id'       => $organizationId,
            ':full_name'    => $d['full_name'],
            ':display_name' => $d['display_name'],
            ':dob'          => $d['date_of_birth'],
            ':jersey'       => $d['jersey_number'],
            ':bat'          => $d['batting_style'],
            ':bowl'         => $d['bowling_style'],
            ':role'         => $d['player_role'],
            ':phone'        => $d['phone'],
            ':city'         => $d['city'],
            ':email'        => $d['email'],
            ':status'       => $d['status'],
            ':created_at'   => $now,
            ':updated_at'   => $now,
        ]);

        $playerId = (int) Database::connection()->lastInsertId();
        Logger::audit('player.created', 'players', $playerId, null, ['full_name' => $d['full_name'], 'role' => $d['player_role']], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => "Player '{$d['full_name']}' created successfully.",
            'status_code' => 201,
            'errors'      => [],
            'player'      => $this->players->findById($organizationId, $playerId) ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, player?: array<string, mixed>}
     */
    public function update(int $organizationId, string $playerUuid, array $input, int $actorUserId): array
    {
        $existing = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Player not found in your organization.', 'status_code' => 404, 'errors' => []];
        }

        $checked = $this->validatePlayerInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        $dup = $this->players->findDuplicate($organizationId, $d['full_name'], $d['phone'], $d['city'], (int) $existing['id']);
        if ($dup !== null) {
            return [
                'ok'          => false,
                'message'     => "Another player ('{$dup['full_name']}') already uses this phone number or name+city.",
                'status_code' => 422,
                'errors'      => ['full_name' => ['Duplicate player identity in this organization.']],
            ];
        }

        Database::connection()->prepare(
            'UPDATE players
             SET full_name = :full_name, display_name = :display_name, date_of_birth = :dob,
                 jersey_number = :jersey, batting_style = :bat, bowling_style = :bowl,
                 player_role = :role, phone = :phone, city = :city, email = :email,
                 status = :status, updated_at = :now
             WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':full_name'    => $d['full_name'],
            ':display_name' => $d['display_name'],
            ':dob'          => $d['date_of_birth'],
            ':jersey'       => $d['jersey_number'],
            ':bat'          => $d['batting_style'],
            ':bowl'         => $d['bowling_style'],
            ':role'         => $d['player_role'],
            ':phone'        => $d['phone'],
            ':city'         => $d['city'],
            ':email'        => $d['email'],
            ':status'       => $d['status'],
            ':now'          => utc_now(),
            ':org_id'       => $organizationId,
            ':id'           => (int) $existing['id'],
        ]);

        Logger::audit('player.updated', 'players', (int) $existing['id'], ['full_name' => $existing['full_name']], ['full_name' => $d['full_name']], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => 'Player profile updated successfully.',
            'status_code' => 200,
            'errors'      => [],
            'player'      => $this->players->findById($organizationId, (int) $existing['id']) ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, path?: string}
     */
    public function uploadPhoto(int $organizationId, string $playerUuid, array $file, int $actorUserId): array
    {
        $player = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$player) {
            return ['ok' => false, 'message' => 'Player not found in your organization.', 'status_code' => 404];
        }

        $uploaded = MediaUploadHelper::uploadImage(
            $organizationId,
            $actorUserId,
            $file,
            'player-photos',
            'player_photo',
            'player-' . $player['id'],
            2 * 1024 * 1024
        );
        if (!$uploaded['ok']) {
            return $uploaded;
        }

        Database::connection()->prepare(
            'UPDATE players SET photo_media_id = :mid, updated_at = :now WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':mid'    => $uploaded['media_id'],
            ':now'    => utc_now(),
            ':org_id' => $organizationId,
            ':id'     => (int) $player['id'],
        ]);

        Logger::audit('player.photo_uploaded', 'players', (int) $player['id'], null, ['path' => $uploaded['public_path']], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Player photo uploaded successfully.', 'status_code' => 200, 'path' => $uploaded['public_path']];
    }

    /**
     * Remove the currently linked player photo (tenant-scoped).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function removePhoto(int $organizationId, string $playerUuid, int $actorUserId): array
    {
        $player = $this->players->findByUuid($organizationId, $playerUuid);
        if (!$player) {
            return ['ok' => false, 'message' => 'Player not found in your organization.', 'status_code' => 404];
        }

        Database::connection()->prepare(
            'UPDATE players SET photo_media_id = NULL, updated_at = :now WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':now'    => utc_now(),
            ':org_id' => $organizationId,
            ':id'     => (int) $player['id'],
        ]);

        Logger::audit('player.photo_removed', 'players', (int) $player['id'], null, [], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Player photo removed.', 'status_code' => 200];
    }

    /**
     * Parse and validate raw CSV text into normalized rows (reusable by unit tests & file upload).
     *
     * @return array{ok: bool, message: string, rows: array<int, array<string, mixed>>, errors: string[]}
     */
    public function parseCsvContent(string $csvText): array
    {
        $lines = preg_split("/\r\n|\n|\r/", ltrim($csvText, "\xEF\xBB\xBF")) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== ''));

        if ($lines === []) {
            return ['ok' => false, 'message' => 'CSV file is empty.', 'rows' => [], 'errors' => ['CSV file contains no rows.']];
        }

        $headers = array_map(static fn ($h): string => strtolower(trim((string) $h)), str_getcsv(array_shift($lines), ',', '"', '\\'));
        if (!in_array('full_name', $headers, true)) {
            return ['ok' => false, 'message' => 'CSV must include a "full_name" header column.', 'rows' => [], 'errors' => ['Missing required header: full_name']];
        }
        if (count($lines) > self::MAX_CSV_ROWS) {
            return ['ok' => false, 'message' => 'CSV exceeds maximum limit of ' . self::MAX_CSV_ROWS . ' rows per import.', 'rows' => [], 'errors' => ['Too many rows.']];
        }

        $parsed = [];
        $errors = [];
        foreach ($lines as $idx => $line) {
            $rowNum = $idx + 2;
            $values = str_getcsv($line, ',', '"', '\\');
            $assoc = [];
            foreach ($headers as $colIdx => $colName) {
                $assoc[$colName] = isset($values[$colIdx]) ? trim((string) $values[$colIdx]) : '';
            }

            // Normalize friendly CSV aliases
            if (($assoc['batting_style'] ?? '') === '') {
                $assoc['batting_style'] = 'unknown';
            }
            if (($assoc['player_role'] ?? '') === '') {
                $assoc['player_role'] = 'all_rounder';
            }

            $check = $this->validatePlayerInput($assoc);
            if (!$check['ok']) {
                $flatErr = implode(' ', array_merge(...array_values($check['errors'])));
                $errors[] = "Row {$rowNum}: {$flatErr}";
                continue;
            }
            $parsed[] = $assoc;
        }

        return [
            'ok'      => true,
            'message' => count($parsed) . ' valid row(s) parsed.',
            'rows'    => $parsed,
            'errors'  => $errors,
        ];
    }

    /**
     * Import players from an uploaded CSV file into the verified organization,
     * reusing existing player identities (zero duplicates) and optionally assigning to a squad.
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, summary?: array<string, mixed>}
     */
    public function importFromUploadedCsv(
        int $organizationId,
        array $file,
        int $actorUserId,
        ?string $teamUuid = null,
        ?TeamService $teamService = null
    ): array {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Please choose a valid CSV file.', 'status_code' => 422];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_CSV_BYTES) {
            return ['ok' => false, 'message' => 'CSV file must be smaller than 1 MB.', 'status_code' => 422];
        }
        $origName = strtolower((string) ($file['name'] ?? ''));
        if (!str_ends_with($origName, '.csv')) {
            return ['ok' => false, 'message' => 'Only .csv files are accepted.', 'status_code' => 422];
        }
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Invalid uploaded CSV file.', 'status_code' => 422];
        }

        $content = file_get_contents($tmpPath);
        if ($content === false) {
            return ['ok' => false, 'message' => 'Could not read CSV file.', 'status_code' => 500];
        }

        return $this->importFromCsvString($organizationId, $content, $actorUserId, $teamUuid, $teamService);
    }

    /**
     * @return array{ok: bool, message: string, status_code: int, summary?: array<string, mixed>}
     */
    public function importFromCsvString(
        int $organizationId,
        string $csvText,
        int $actorUserId,
        ?string $teamUuid = null,
        ?TeamService $teamService = null
    ): array {
        $parsed = $this->parseCsvContent($csvText);
        if (!$parsed['ok']) {
            return ['ok' => false, 'message' => $parsed['message'], 'status_code' => 422, 'summary' => ['errors' => $parsed['errors']]];
        }

        $teamSvc = $teamService ?? new TeamService();
        $created = 0;
        $reused = 0;
        $addedToSquad = 0;
        $errors = $parsed['errors'];

        foreach ($parsed['rows'] as $row) {
            $res = $this->create($organizationId, $row, $actorUserId);
            $playerUuid = '';

            if ($res['ok'] && isset($res['player']['uuid'])) {
                $created++;
                $playerUuid = (string) $res['player']['uuid'];
            } elseif (!empty($res['duplicate']) && isset($res['player']['uuid'])) {
                $reused++;
                $playerUuid = (string) $res['player']['uuid'];
            } else {
                $errors[] = $res['message'];
                continue;
            }

            if ($teamUuid !== null && trim($teamUuid) !== '' && $playerUuid !== '') {
                $jersey = isset($row['jersey_number']) && ctype_digit((string) $row['jersey_number']) ? (int) $row['jersey_number'] : null;
                $addRes = $teamSvc->addPlayerToSquad($organizationId, trim($teamUuid), $playerUuid, $actorUserId, null, $jersey);
                if ($addRes['ok']) {
                    $addedToSquad++;
                }
            }
        }

        Logger::audit('player.csv_imported', 'players', null, null, [
            'created'        => $created,
            'reused'         => $reused,
            'added_to_squad' => $addedToSquad,
            'error_count'    => count($errors),
        ], $organizationId, $actorUserId);

        $msg = "CSV import finished: {$created} created, {$reused} existing reused" .
            ($teamUuid ? ", {$addedToSquad} added to squad" : '') .
            (count($errors) > 0 ? ', ' . count($errors) . ' row warning(s).' : '.');

        return [
            'ok'          => true,
            'message'     => $msg,
            'status_code' => 200,
            'summary'     => [
                'created'        => $created,
                'reused'         => $reused,
                'added_to_squad' => $addedToSquad,
                'errors'         => $errors,
            ],
        ];
    }

    /** Neutralize leading spreadsheet formula characters (=, +, -, @, tab, CR). */
    public static function sanitizeCsvFormula(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return ltrim($trimmed, "=+-@\t\r ");
        }
        return $trimmed;
    }

    private static function nullIfEmpty(string $val, int $max): ?string
    {
        $trimmed = trim($val);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }
}
