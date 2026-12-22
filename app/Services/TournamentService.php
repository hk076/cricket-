<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Validator;
use App\Repositories\TournamentRepository;
use PDO;

/**
 * Multi-Tenant Tournament Management Service.
 *
 * Uses existing schema tables exclusively: tournaments, tournament_stages,
 * tournament_groups, tournament_teams, teams, media_files.
 * Structured metadata (registration_deadline, entry_fee, prize_config,
 * custom_rules, logo_path, group_qualification) lives inside tournaments.rules_json.
 *
 * Every mutation strictly requires a server-verified $organizationId.
 */
final class TournamentService
{
    public const ALLOWED_FORMATS = [
        'league'         => 'League',
        'knockout'       => 'Knockout',
        'group_knockout' => 'Group + Knockout',
        'ipl_playoffs'   => 'IPL-style League & Playoffs',
        'custom'         => 'Custom Tournament',
    ];

    public const ALLOWED_BALL_TYPES = [
        'leather'   => 'Leather Ball',
        'tennis'    => 'Tennis Ball',
        'soft_ball' => 'Soft Ball',
        'other'     => 'Other',
    ];

    public const ALLOWED_STATUSES = [
        'draft'        => 'Draft',
        'registration' => 'Registration Open',
        'live'         => 'Live',
        'completed'    => 'Completed',
        'archived'     => 'Archived',
    ];

    public const ALLOWED_VISIBILITIES = [
        'public'   => 'Public',
        'unlisted' => 'Unlisted',
        'private'  => 'Private',
    ];

    /** @var array<string, array{label: string, stage_type: string}> */
    public const STAGE_PRESETS = [
        'league_stage'  => ['label' => 'League Stage',  'stage_type' => 'league'],
        'group_stage'   => ['label' => 'Group Stage',   'stage_type' => 'group'],
        'round_of_32'   => ['label' => 'Round of 32',   'stage_type' => 'knockout'],
        'round_of_16'   => ['label' => 'Round of 16',   'stage_type' => 'knockout'],
        'quarter_final' => ['label' => 'Quarter Final', 'stage_type' => 'knockout'],
        'semi_final'    => ['label' => 'Semi Final',    'stage_type' => 'playoff'],
        'final'         => ['label' => 'Final',         'stage_type' => 'knockout'],
        'custom'        => ['label' => 'Custom Stage',  'stage_type' => 'custom'],
    ];

    public const ALLOWED_STAGE_TYPES = ['league', 'group', 'playoff', 'knockout', 'custom'];

    public const ALLOWED_IMAGE_MIMES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public const MAX_LOGO_BYTES = 2 * 1024 * 1024;
    public const MAX_BANNER_BYTES = 4 * 1024 * 1024;

    private TournamentRepository $repo;

    public function __construct(?TournamentRepository $repo = null)
    {
        $this->repo = $repo ?? new TournamentRepository();
    }

    public function repository(): TournamentRepository
    {
        return $this->repo;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, data?: array<string, mixed>}
     */
    public function validateTournamentInput(array $input, bool $isUpdate = false): array
    {
        $validator = new Validator();
        $validator->validate($input, [
            'name'         => 'required|string|min:3|max:180',
            'short_name'   => 'string|max:40',
            'season_label' => 'string|max:40',
            'description'  => 'string|max:5000',
        ]);
        $errors = $validator->errors();

        $format = trim((string) ($input['format'] ?? 'league'));
        if (!array_key_exists($format, self::ALLOWED_FORMATS)) {
            $errors['format'][] = 'Please choose a valid tournament format.';
        }

        $ballType = trim((string) ($input['ball_type'] ?? 'leather'));
        if (!array_key_exists($ballType, self::ALLOWED_BALL_TYPES)) {
            $errors['ball_type'][] = 'Please choose a valid ball type.';
        }

        $visibility = trim((string) ($input['visibility'] ?? 'public'));
        if (!array_key_exists($visibility, self::ALLOWED_VISIBILITIES)) {
            $errors['visibility'][] = 'Please choose a valid visibility option.';
        }

        $overs = filter_var($input['overs_per_innings'] ?? 20, FILTER_VALIDATE_INT);
        if ($overs === false || $overs < 1 || $overs > 90) {
            $errors['overs_per_innings'][] = 'Overs per innings must be an integer between 1 and 90.';
        }

        $ballsPerOver = filter_var($input['balls_per_over'] ?? 6, FILTER_VALIDATE_INT);
        if ($ballsPerOver === false || $ballsPerOver < 4 || $ballsPerOver > 8) {
            $errors['balls_per_over'][] = 'Balls per over must be between 4 and 8.';
        }

        $maxTeams = filter_var($input['max_teams'] ?? 32, FILTER_VALIDATE_INT);
        if ($maxTeams === false || $maxTeams < 2 || $maxTeams > 128) {
            $errors['max_teams'][] = 'Maximum teams must be between 2 and 128.';
        }

        $startDate = self::normalizeDate((string) ($input['start_date'] ?? ''));
        $endDate = self::normalizeDate((string) ($input['end_date'] ?? ''));
        $regDeadline = self::normalizeDate((string) ($input['registration_deadline'] ?? ''));

        if (trim((string) ($input['start_date'] ?? '')) !== '' && $startDate === null) {
            $errors['start_date'][] = 'Start date must be in YYYY-MM-DD format.';
        }
        if (trim((string) ($input['end_date'] ?? '')) !== '' && $endDate === null) {
            $errors['end_date'][] = 'End date must be in YYYY-MM-DD format.';
        }
        if (trim((string) ($input['registration_deadline'] ?? '')) !== '' && $regDeadline === null) {
            $errors['registration_deadline'][] = 'Registration deadline must be in YYYY-MM-DD format.';
        }
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            $errors['end_date'][] = 'End date cannot be earlier than the start date.';
        }
        if ($regDeadline !== null && $endDate !== null && $regDeadline > $endDate) {
            $errors['registration_deadline'][] = 'Registration deadline cannot be after the tournament end date.';
        }

        $entryFeeRaw = trim((string) ($input['entry_fee'] ?? '0'));
        $entryFee = is_numeric($entryFeeRaw) ? (float) $entryFeeRaw : -1.0;
        if ($entryFee < 0 || $entryFee > 10000000) {
            $errors['entry_fee'][] = 'Entry fee must be a valid amount (0 or greater).';
        }

        $prizePoolRaw = trim((string) ($input['prize_total_pool'] ?? '0'));
        $prizePool = $prizePoolRaw === '' ? 0.0 : (is_numeric($prizePoolRaw) ? (float) $prizePoolRaw : -1.0);
        if ($prizePool < 0 || $prizePool > 100000000) {
            $errors['prize_total_pool'][] = 'Total prize pool must be a valid non-negative amount.';
        }

        $wideRuns = filter_var($input['wide_runs'] ?? 1, FILTER_VALIDATE_INT);
        $noBallRuns = filter_var($input['no_ball_runs'] ?? 1, FILTER_VALIDATE_INT);
        if ($wideRuns === false || $wideRuns < 0 || $wideRuns > 5) {
            $errors['wide_runs'][] = 'Wide runs penalty must be between 0 and 5.';
        }
        if ($noBallRuns === false || $noBallRuns < 0 || $noBallRuns > 5) {
            $errors['no_ball_runs'][] = 'No-ball runs penalty must be between 0 and 5.';
        }

        $pointsWin = is_numeric((string) ($input['points_win'] ?? 2)) ? (float) ($input['points_win'] ?? 2) : -1.0;
        $pointsTie = is_numeric((string) ($input['points_tie'] ?? 1)) ? (float) ($input['points_tie'] ?? 1) : -1.0;
        $pointsNr = is_numeric((string) ($input['points_no_result'] ?? 1)) ? (float) ($input['points_no_result'] ?? 1) : -1.0;
        $pointsLoss = is_numeric((string) ($input['points_loss'] ?? 0)) ? (float) ($input['points_loss'] ?? 0) : -1.0;
        if ($pointsWin < 0 || $pointsTie < 0 || $pointsNr < 0 || $pointsLoss < 0 || $pointsWin > 10) {
            $errors['points_win'][] = 'Points configuration must be non-negative values (max 10 for win).';
        }

        if ($errors !== []) {
            return [
                'ok'          => false,
                'message'     => 'Please fix the highlighted tournament fields.',
                'status_code' => 422,
                'errors'      => $errors,
            ];
        }

        $currency = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($input['entry_fee_currency'] ?? 'INR')) ?: 'INR', 0, 3));
        if (strlen($currency) !== 3) {
            $currency = 'INR';
        }

        return [
            'ok'          => true,
            'message'     => 'Valid tournament input.',
            'status_code' => 200,
            'errors'      => [],
            'data'        => [
                'name'                  => trim((string) $input['name']),
                'short_name'            => self::nullIfEmpty((string) ($input['short_name'] ?? ''), 40),
                'season_label'          => self::nullIfEmpty((string) ($input['season_label'] ?? ''), 40),
                'format'                => $format,
                'ball_type'             => $ballType,
                'overs_per_innings'     => (int) $overs,
                'balls_per_over'        => (int) $ballsPerOver,
                'max_teams'             => (int) $maxTeams,
                'wide_runs'             => (int) $wideRuns,
                'no_ball_runs'          => (int) $noBallRuns,
                'free_hit_on_no_ball'   => !empty($input['free_hit_on_no_ball']) ? 1 : 0,
                'super_over_enabled'    => !empty($input['super_over_enabled']) ? 1 : 0,
                'points_win'            => round($pointsWin, 2),
                'points_tie'            => round($pointsTie, 2),
                'points_no_result'      => round($pointsNr, 2),
                'points_loss'           => round($pointsLoss, 2),
                'nrr_all_out_full_quota'=> !empty($input['nrr_all_out_full_quota']) ? 1 : 0,
                'visibility'            => $visibility,
                'start_date'            => $startDate,
                'end_date'              => $endDate,
                'description'           => self::nullIfEmpty((string) ($input['description'] ?? ''), 5000),
                'meta'                  => [
                    'registration_deadline' => $regDeadline,
                    'entry_fee'             => round($entryFee, 2),
                    'entry_fee_currency'    => $currency,
                    'custom_rules'          => mb_substr(trim((string) ($input['custom_rules'] ?? '')), 0, 8000),
                    'prize_config'          => [
                        'total_pool'  => round($prizePool, 2),
                        'winner'      => mb_substr(trim((string) ($input['prize_winner'] ?? '')), 0, 120),
                        'runner_up'   => mb_substr(trim((string) ($input['prize_runner_up'] ?? '')), 0, 120),
                        'mvp'         => mb_substr(trim((string) ($input['prize_mvp'] ?? '')), 0, 120),
                        'best_batter' => mb_substr(trim((string) ($input['prize_best_batter'] ?? '')), 0, 120),
                        'best_bowler' => mb_substr(trim((string) ($input['prize_best_bowler'] ?? '')), 0, 120),
                        'notes'       => mb_substr(trim((string) ($input['prize_notes'] ?? '')), 0, 500),
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, tournament?: array<string, mixed>}
     */
    public function create(int $organizationId, array $input, int $actorUserId): array
    {
        $checked = $this->validateTournamentInput($input, false);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        $baseSlug = self::slugify($d['name']);
        $slug = $baseSlug;
        $attempt = 1;
        while ($this->repo->slugExists($organizationId, $slug)) {
            $attempt++;
            $slug = $baseSlug . '-' . $attempt;
        }

        $uuid = AuthService::generateUuidV4();
        $now = utc_now();
        $rulesJson = json_encode($d['meta'] + [
            'logo_media_id'       => null,
            'logo_path'           => null,
            'group_qualification' => (object) [],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO tournaments (
                uuid, organization_id, name, slug, short_name, season_label, format, ball_type,
                overs_per_innings, balls_per_over, max_teams, wide_runs, no_ball_runs,
                free_hit_on_no_ball, super_over_enabled, points_win, points_tie, points_no_result,
                points_loss, nrr_all_out_full_quota, rules_json, visibility, status,
                start_date, end_date, description, created_by_user_id, created_at, updated_at
             ) VALUES (
                :uuid, :org_id, :name, :slug, :short_name, :season_label, :format, :ball_type,
                :overs, :balls, :max_teams, :wide_runs, :no_ball_runs,
                :free_hit, :super_over, :pts_win, :pts_tie, :pts_nr,
                :pts_loss, :nrr_full, :rules_json, :visibility, \'draft\',
                :start_date, :end_date, :description, :creator, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':uuid'         => $uuid,
            ':org_id'       => $organizationId,
            ':name'         => $d['name'],
            ':slug'         => $slug,
            ':short_name'   => $d['short_name'],
            ':season_label' => $d['season_label'],
            ':format'       => $d['format'],
            ':ball_type'    => $d['ball_type'],
            ':overs'        => $d['overs_per_innings'],
            ':balls'        => $d['balls_per_over'],
            ':max_teams'    => $d['max_teams'],
            ':wide_runs'    => $d['wide_runs'],
            ':no_ball_runs' => $d['no_ball_runs'],
            ':free_hit'     => $d['free_hit_on_no_ball'],
            ':super_over'   => $d['super_over_enabled'],
            ':pts_win'      => $d['points_win'],
            ':pts_tie'      => $d['points_tie'],
            ':pts_nr'       => $d['points_no_result'],
            ':pts_loss'     => $d['points_loss'],
            ':nrr_full'     => $d['nrr_all_out_full_quota'],
            ':rules_json'   => $rulesJson,
            ':visibility'   => $d['visibility'],
            ':start_date'   => $d['start_date'],
            ':end_date'     => $d['end_date'],
            ':description'  => $d['description'],
            ':creator'      => $actorUserId,
            ':created_at'   => $now,
            ':updated_at'   => $now,
        ]);

        $tournId = (int) $pdo->lastInsertId();
        Logger::audit('tournament.created', 'tournaments', $tournId, null, [
            'name'   => $d['name'],
            'format' => $d['format'],
            'status' => 'draft',
        ], $organizationId, $actorUserId);

        $created = $this->repo->findById($organizationId, $tournId);
        return [
            'ok'          => true,
            'message'     => 'Tournament created successfully as draft.',
            'status_code' => 201,
            'errors'      => [],
            'tournament'  => $created ? self::decorateTournament($created) : null,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, tournament?: array<string, mixed>}
     */
    public function update(int $organizationId, string $tournamentUuid, array $input, int $actorUserId): array
    {
        $existing = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404, 'errors' => []];
        }
        if ((string) $existing['status'] === 'archived') {
            return ['ok' => false, 'message' => 'Archived tournaments cannot be edited.', 'status_code' => 422, 'errors' => []];
        }

        $checked = $this->validateTournamentInput($input, true);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        // Preserve logo & group_qualification metadata inside rules_json
        $oldRules = self::decodeRules($existing['rules_json'] ?? null);
        $mergedRules = $d['meta'] + [
            'logo_media_id'       => $oldRules['logo_media_id'] ?? null,
            'logo_path'           => $oldRules['logo_path'] ?? null,
            'group_qualification' => $oldRules['group_qualification'] ?? (object) [],
        ];

        $stmt = Database::connection()->prepare(
            'UPDATE tournaments
             SET name = :name, short_name = :short_name, season_label = :season_label,
                 format = :format, ball_type = :ball_type, overs_per_innings = :overs,
                 balls_per_over = :balls, max_teams = :max_teams, wide_runs = :wide_runs,
                 no_ball_runs = :no_ball_runs, free_hit_on_no_ball = :free_hit,
                 super_over_enabled = :super_over, points_win = :pts_win, points_tie = :pts_tie,
                 points_no_result = :pts_nr, points_loss = :pts_loss,
                 nrr_all_out_full_quota = :nrr_full, rules_json = :rules_json,
                 visibility = :visibility, start_date = :start_date, end_date = :end_date,
                 description = :description, updated_at = :updated_at
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':name'         => $d['name'],
            ':short_name'   => $d['short_name'],
            ':season_label' => $d['season_label'],
            ':format'       => $d['format'],
            ':ball_type'    => $d['ball_type'],
            ':overs'        => $d['overs_per_innings'],
            ':balls'        => $d['balls_per_over'],
            ':max_teams'    => $d['max_teams'],
            ':wide_runs'    => $d['wide_runs'],
            ':no_ball_runs' => $d['no_ball_runs'],
            ':free_hit'     => $d['free_hit_on_no_ball'],
            ':super_over'   => $d['super_over_enabled'],
            ':pts_win'      => $d['points_win'],
            ':pts_tie'      => $d['points_tie'],
            ':pts_nr'       => $d['points_no_result'],
            ':pts_loss'     => $d['points_loss'],
            ':nrr_full'     => $d['nrr_all_out_full_quota'],
            ':rules_json'   => json_encode($mergedRules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':visibility'   => $d['visibility'],
            ':start_date'   => $d['start_date'],
            ':end_date'     => $d['end_date'],
            ':description'  => $d['description'],
            ':updated_at'   => utc_now(),
            ':org_id'       => $organizationId,
            ':id'           => (int) $existing['id'],
        ]);

        Logger::audit('tournament.updated', 'tournaments', (int) $existing['id'], [
            'name'   => $existing['name'],
            'format' => $existing['format'],
        ], [
            'name'   => $d['name'],
            'format' => $d['format'],
        ], $organizationId, $actorUserId);

        $updated = $this->repo->findById($organizationId, (int) $existing['id']);
        return [
            'ok'          => true,
            'message'     => 'Tournament details updated successfully.',
            'status_code' => 200,
            'errors'      => [],
            'tournament'  => $updated ? self::decorateTournament($updated) : null,
        ];
    }

    /**
     * Publish a draft/registration tournament so it becomes publicly visible.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function publish(int $organizationId, string $tournamentUuid, int $actorUserId, string $targetStatus = 'registration'): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        if ((string) $tourn['status'] === 'archived') {
            return ['ok' => false, 'message' => 'Archived tournaments cannot be published.', 'status_code' => 422];
        }

        $safeStatus = in_array($targetStatus, ['registration', 'live'], true) ? $targetStatus : 'registration';
        $stmt = Database::connection()->prepare(
            'UPDATE tournaments
             SET status = :status, visibility = \'public\', updated_at = :updated_at
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':status'     => $safeStatus,
            ':updated_at' => utc_now(),
            ':org_id'     => $organizationId,
            ':id'         => (int) $tourn['id'],
        ]);

        Logger::audit('tournament.published', 'tournaments', (int) $tourn['id'], [
            'status'     => $tourn['status'],
            'visibility' => $tourn['visibility'],
        ], [
            'status'     => $safeStatus,
            'visibility' => 'public',
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Tournament published successfully.', 'status_code' => 200];
    }

    /**
     * Archive a tournament inside the verified organization.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function archive(int $organizationId, string $tournamentUuid, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        if ((string) $tourn['status'] === 'archived') {
            return ['ok' => false, 'message' => 'Tournament is already archived.', 'status_code' => 422];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE tournaments
             SET status = \'archived\', visibility = \'private\', updated_at = :updated_at
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':updated_at' => utc_now(),
            ':org_id'     => $organizationId,
            ':id'         => (int) $tourn['id'],
        ]);

        Logger::audit('tournament.archived', 'tournaments', (int) $tourn['id'], [
            'status' => $tourn['status'],
        ], [
            'status' => 'archived',
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Tournament archived successfully.', 'status_code' => 200];
    }

    /**
     * Hardened Tournament Logo or Banner Upload (MIME verified, randomized name, path confined).
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, path?: string}
     */
    public function uploadMedia(int $organizationId, string $tournamentUuid, string $kind, array $file, int $actorUserId): array
    {
        if (!in_array($kind, ['logo', 'banner'], true)) {
            return ['ok' => false, 'message' => 'Invalid media type requested.', 'status_code' => 422];
        }
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        if ((string) $tourn['status'] === 'archived') {
            return ['ok' => false, 'message' => 'Archived tournaments cannot be modified.', 'status_code' => 422];
        }
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Please select a valid image file.', 'status_code' => 422];
        }

        $maxBytes = $kind === 'banner' ? self::MAX_BANNER_BYTES : self::MAX_LOGO_BYTES;
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $limitMb = (int) ($maxBytes / (1024 * 1024));
            return ['ok' => false, 'message' => "Image must be smaller than {$limitMb} MB.", 'status_code' => 422];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Invalid uploaded file.', 'status_code' => 422];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        if (!array_key_exists($mime, self::ALLOWED_IMAGE_MIMES)) {
            return ['ok' => false, 'message' => 'Only PNG, JPEG, and WebP images are allowed.', 'status_code' => 422];
        }

        $ext = self::ALLOWED_IMAGE_MIMES[$mime];
        $subDir = $kind === 'banner' ? 'tournament-banners' : 'tournament-logos';
        $filename = "tourn-{$organizationId}-{$tourn['id']}-" . bin2hex(random_bytes(10)) . ".{$ext}";
        $targetDir = base_path("public/uploads/{$subDir}");
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0750, true);
        }
        $realDir = realpath($targetDir);
        if ($realDir === false) {
            return ['ok' => false, 'message' => 'Upload directory is not accessible.', 'status_code' => 500];
        }
        $destPath = $realDir . DIRECTORY_SEPARATOR . $filename;
        if (!str_starts_with($destPath, $realDir . DIRECTORY_SEPARATOR)) {
            return ['ok' => false, 'message' => 'Invalid upload destination.', 'status_code' => 400];
        }
        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['ok' => false, 'message' => 'Failed to save uploaded image.', 'status_code' => 500];
        }

        $publicPath = "/uploads/{$subDir}/{$filename}";
        $checksum = hash_file('sha256', $destPath) ?: null;
        $origName = mb_substr(basename((string) ($file['name'] ?? $filename)), 0, 255);
        $purpose = $kind === 'banner' ? 'tournament_banner' : 'other';

        $tournId = (int) $tourn['id'];
        $existingRules = self::decodeRules($tourn['rules_json'] ?? null);

        Database::transaction(static function (PDO $tx) use ($organizationId, $tournId, $actorUserId, $purpose, $publicPath, $origName, $mime, $size, $checksum, $kind, $existingRules): void {
            $now = utc_now();
            $m = $tx->prepare(
                'INSERT INTO media_files (uuid, organization_id, uploaded_by_user_id, purpose, storage_disk, storage_path, original_filename, mime_type, file_size_bytes, sha256_checksum, visibility, created_at, updated_at)
                 VALUES (:uuid, :org_id, :user_id, :purpose, \'local\', :path, :orig, :mime, :size, :checksum, \'public\', :created_at, :updated_at)'
            );
            $m->execute([
                ':uuid'       => AuthService::generateUuidV4(),
                ':org_id'     => $organizationId,
                ':user_id'    => $actorUserId,
                ':purpose'    => $purpose,
                ':path'       => $publicPath,
                ':orig'       => $origName,
                ':mime'       => $mime,
                ':size'       => $size,
                ':checksum'   => $checksum,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
            $mediaId = (int) $tx->lastInsertId();

            if ($kind === 'banner') {
                $u = $tx->prepare('UPDATE tournaments SET banner_media_id = :mid, updated_at = :now WHERE organization_id = :org_id AND id = :id');
                $u->execute([':mid' => $mediaId, ':now' => $now, ':org_id' => $organizationId, ':id' => $tournId]);
            } else {
                $existingRules['logo_media_id'] = $mediaId;
                $existingRules['logo_path'] = $publicPath;
                $u = $tx->prepare('UPDATE tournaments SET rules_json = :rules, updated_at = :now WHERE organization_id = :org_id AND id = :id');
                $u->execute([
                    ':rules'  => json_encode($existingRules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ':now'    => $now,
                    ':org_id' => $organizationId,
                    ':id'     => $tournId,
                ]);
            }
        });

        Logger::audit("tournament.{$kind}_uploaded", 'tournaments', $tournId, null, ['path' => $publicPath], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => ucfirst($kind) . ' image uploaded successfully.', 'status_code' => 200, 'path' => $publicPath];
    }

    // -------------------------------------------------------------------------
    // Stage Management
    // -------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, stage?: array<string, mixed>}
     */
    public function addStage(int $organizationId, string $tournamentUuid, array $input, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];

        $presetKey = trim((string) ($input['stage_preset'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        $stageType = trim((string) ($input['stage_type'] ?? 'custom'));

        if ($presetKey !== '' && isset(self::STAGE_PRESETS[$presetKey])) {
            if ($name === '') {
                $name = self::STAGE_PRESETS[$presetKey]['label'];
            }
            $stageType = self::STAGE_PRESETS[$presetKey]['stage_type'];
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return ['ok' => false, 'message' => 'Stage name must be between 2 and 100 characters.', 'status_code' => 422];
        }
        if (!in_array($stageType, self::ALLOWED_STAGE_TYPES, true)) {
            $stageType = 'custom';
        }

        $orderInput = filter_var($input['stage_order'] ?? null, FILTER_VALIDATE_INT);
        $stageOrder = ($orderInput !== false && $orderInput >= 1 && $orderInput <= 99)
            ? (int) $orderInput
            : $this->repo->nextStageOrder($organizationId, $tournId);

        $advancingRaw = trim((string) ($input['advancing_teams_count'] ?? ''));
        $advancing = ($advancingRaw !== '' && ctype_digit($advancingRaw)) ? (int) $advancingRaw : null;

        $stageUuid = AuthService::generateUuidV4();
        $now = utc_now();

        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO tournament_stages (uuid, organization_id, tournament_id, name, stage_type, stage_order, advancing_teams_count, status, created_at, updated_at)
                 VALUES (:uuid, :org_id, :tourn_id, :name, :stage_type, :stage_order, :advancing, \'pending\', :created_at, :updated_at)'
            );
            $stmt->execute([
                ':uuid'        => $stageUuid,
                ':org_id'      => $organizationId,
                ':tourn_id'    => $tournId,
                ':name'        => $name,
                ':stage_type'  => $stageType,
                ':stage_order' => $stageOrder,
                ':advancing'   => $advancing,
                ':created_at'  => $now,
                ':updated_at'  => $now,
            ]);
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['ok' => false, 'message' => 'Stage order already exists. Please choose another order number.', 'status_code' => 422];
            }
            throw $e;
        }

        $stageId = (int) Database::connection()->lastInsertId();
        Logger::audit('tournament.stage_added', 'tournament_stages', $stageId, null, [
            'tournament_id' => $tournId,
            'name'          => $name,
            'stage_type'    => $stageType,
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => "Stage '{$name}' added.",
            'status_code' => 201,
            'stage'       => $this->repo->findStageByUuid($organizationId, $tournId, $stageUuid) ?? [],
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function deleteStage(int $organizationId, string $tournamentUuid, string $stageUuid, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];
        $stage = $this->repo->findStageByUuid($organizationId, $tournId, $stageUuid);
        if (!$stage) {
            return ['ok' => false, 'message' => 'Stage not found.', 'status_code' => 404];
        }
        if ($this->repo->countMatchesForStage($organizationId, $tournId, (int) $stage['id']) > 0) {
            return ['ok' => false, 'message' => 'Cannot remove a stage that already has scheduled matches.', 'status_code' => 422];
        }

        // Detach groups from this stage first to satisfy FK constraints cleanly
        $pdo = Database::connection();
        Database::transaction(static function (PDO $tx) use ($organizationId, $tournId, $stage): void {
            $tx->prepare('UPDATE tournament_groups SET stage_id = NULL WHERE organization_id = :org_id AND tournament_id = :tourn_id AND stage_id = :stage_id')
               ->execute([':org_id' => $organizationId, ':tourn_id' => $tournId, ':stage_id' => (int) $stage['id']]);
            $tx->prepare('DELETE FROM tournament_stages WHERE organization_id = :org_id AND tournament_id = :tourn_id AND id = :id')
               ->execute([':org_id' => $organizationId, ':tourn_id' => $tournId, ':id' => (int) $stage['id']]);
        });

        Logger::audit('tournament.stage_deleted', 'tournament_stages', (int) $stage['id'], ['name' => $stage['name']], null, $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Stage removed.', 'status_code' => 200];
    }

    // -------------------------------------------------------------------------
    // Group Management & Team Assignment
    // -------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, group?: array<string, mixed>}
     */
    public function createGroup(int $organizationId, string $tournamentUuid, array $input, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];

        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            return ['ok' => false, 'message' => 'Group name must be between 2 and 80 characters.', 'status_code' => 422];
        }

        $stageId = null;
        $stageUuid = trim((string) ($input['stage_uuid'] ?? ''));
        if ($stageUuid !== '') {
            $stage = $this->repo->findStageByUuid($organizationId, $tournId, $stageUuid);
            if (!$stage) {
                return ['ok' => false, 'message' => 'Selected stage was not found in this tournament.', 'status_code' => 422];
            }
            $stageId = (int) $stage['id'];
        }

        $sortOrder = filter_var($input['sort_order'] ?? 1, FILTER_VALIDATE_INT);
        $safeOrder = ($sortOrder !== false && $sortOrder >= 1 && $sortOrder <= 999) ? (int) $sortOrder : 1;

        $qualifyCount = max(0, min(32, (int) ($input['qualify_count'] ?? 2)));
        $qualifyRule = mb_substr(trim((string) ($input['qualification_rule'] ?? '')), 0, 240);

        $groupUuid = AuthService::generateUuidV4();
        $now = utc_now();

        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO tournament_groups (uuid, organization_id, tournament_id, stage_id, name, sort_order, created_at, updated_at)
                 VALUES (:uuid, :org_id, :tourn_id, :stage_id, :name, :sort_order, :created_at, :updated_at)'
            );
            $stmt->execute([
                ':uuid'       => $groupUuid,
                ':org_id'     => $organizationId,
                ':tourn_id'   => $tournId,
                ':stage_id'   => $stageId,
                ':name'       => $name,
                ':sort_order' => $safeOrder,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['ok' => false, 'message' => 'A group with this name already exists in the tournament.', 'status_code' => 422];
            }
            throw $e;
        }

        $groupId = (int) Database::connection()->lastInsertId();
        $this->saveGroupQualificationRule($organizationId, $tourn, $groupUuid, $qualifyCount, $qualifyRule);

        Logger::audit('tournament.group_created', 'tournament_groups', $groupId, null, [
            'tournament_id' => $tournId,
            'name'          => $name,
            'qualify_count' => $qualifyCount,
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => "Group '{$name}' created.",
            'status_code' => 201,
            'group'       => $this->repo->findGroupByUuid($organizationId, $tournId, $groupUuid) ?? [],
        ];
    }

    /**
     * Edit group name, sort order, stage link, and qualification rules.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function updateGroup(int $organizationId, string $tournamentUuid, string $groupUuid, array $input, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];
        $group = $this->repo->findGroupByUuid($organizationId, $tournId, $groupUuid);
        if (!$group) {
            return ['ok' => false, 'message' => 'Group not found.', 'status_code' => 404];
        }

        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            return ['ok' => false, 'message' => 'Group name must be between 2 and 80 characters.', 'status_code' => 422];
        }

        $stageId = null;
        $stageUuid = trim((string) ($input['stage_uuid'] ?? ''));
        if ($stageUuid !== '') {
            $stage = $this->repo->findStageByUuid($organizationId, $tournId, $stageUuid);
            if (!$stage) {
                return ['ok' => false, 'message' => 'Selected stage was not found.', 'status_code' => 422];
            }
            $stageId = (int) $stage['id'];
        }

        $sortOrder = max(1, min(999, (int) ($input['sort_order'] ?? (int) $group['sort_order'])));
        $qualifyCount = max(0, min(32, (int) ($input['qualify_count'] ?? 2)));
        $qualifyRule = mb_substr(trim((string) ($input['qualification_rule'] ?? '')), 0, 240);

        try {
            $stmt = Database::connection()->prepare(
                'UPDATE tournament_groups
                 SET name = :name, stage_id = :stage_id, sort_order = :sort_order, updated_at = :updated_at
                 WHERE organization_id = :org_id AND tournament_id = :tourn_id AND id = :id'
            );
            $stmt->execute([
                ':name'       => $name,
                ':stage_id'   => $stageId,
                ':sort_order' => $sortOrder,
                ':updated_at' => utc_now(),
                ':org_id'     => $organizationId,
                ':tourn_id'   => $tournId,
                ':id'         => (int) $group['id'],
            ]);
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['ok' => false, 'message' => 'Another group already uses that name.', 'status_code' => 422];
            }
            throw $e;
        }

        $this->saveGroupQualificationRule($organizationId, $tourn, $groupUuid, $qualifyCount, $qualifyRule);
        Logger::audit('tournament.group_updated', 'tournament_groups', (int) $group['id'], ['name' => $group['name']], [
            'name'          => $name,
            'qualify_count' => $qualifyCount,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Group '{$name}' updated.", 'status_code' => 200];
    }

    /**
     * Add/assign an organization-owned team into a tournament group.
     * Strictly verifies both tournament and team belong to $organizationId.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function assignTeamToGroup(
        int $organizationId,
        string $tournamentUuid,
        string $groupUuid,
        string $teamUuid,
        int $actorUserId
    ): array {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];
        $group = $this->repo->findGroupByUuid($organizationId, $tournId, $groupUuid);
        if (!$group) {
            return ['ok' => false, 'message' => 'Group not found in this tournament.', 'status_code' => 404];
        }
        $team = $this->repo->findTeamByUuid($organizationId, $teamUuid);
        if (!$team) {
            return ['ok' => false, 'message' => 'Team not found in your organization.', 'status_code' => 404];
        }

        $pdo = Database::connection();
        $check = $pdo->prepare(
            'SELECT id FROM tournament_teams WHERE organization_id = :org_id AND tournament_id = :tourn_id AND team_id = :team_id LIMIT 1'
        );
        $check->execute([
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournId,
            ':team_id'  => (int) $team['id'],
        ]);
        $existingEntryId = $check->fetchColumn();

        if ($existingEntryId !== false) {
            $pdo->prepare('UPDATE tournament_teams SET group_id = :gid, updated_at = :now WHERE organization_id = :org_id AND id = :id')
                ->execute([
                    ':gid'    => (int) $group['id'],
                    ':now'    => utc_now(),
                    ':org_id' => $organizationId,
                    ':id'     => (int) $existingEntryId,
                ]);
        } else {
            if ($this->repo->countTournamentTeams($organizationId, $tournId) >= (int) $tourn['max_teams']) {
                return ['ok' => false, 'message' => 'Tournament has reached its maximum team capacity.', 'status_code' => 422];
            }
            $pdo->prepare(
                'INSERT INTO tournament_teams (uuid, organization_id, tournament_id, team_id, group_id, status, created_at, updated_at)
                 VALUES (:uuid, :org_id, :tourn_id, :team_id, :gid, \'approved\', :created_at, :updated_at)'
            )->execute([
                ':uuid'       => AuthService::generateUuidV4(),
                ':org_id'     => $organizationId,
                ':tourn_id'   => $tournId,
                ':team_id'    => (int) $team['id'],
                ':gid'        => (int) $group['id'],
                ':created_at' => utc_now(),
                ':updated_at' => utc_now(),
            ]);
        }

        Logger::audit('tournament.team_assigned_group', 'tournament_teams', $tournId, null, [
            'team_uuid'  => $teamUuid,
            'group_uuid' => $groupUuid,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Team '{$team['name']}' assigned to {$group['name']}.", 'status_code' => 200];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function removeTeamFromGroup(int $organizationId, string $tournamentUuid, string $groupUuid, string $teamUuid, int $actorUserId): array
    {
        $tourn = $this->repo->findByUuid($organizationId, $tournamentUuid);
        if (!$tourn) {
            return ['ok' => false, 'message' => 'Tournament not found in your organization.', 'status_code' => 404];
        }
        $tournId = (int) $tourn['id'];
        $group = $this->repo->findGroupByUuid($organizationId, $tournId, $groupUuid);
        $team = $this->repo->findTeamByUuid($organizationId, $teamUuid);
        if (!$group || !$team) {
            return ['ok' => false, 'message' => 'Group or team not found.', 'status_code' => 404];
        }

        Database::connection()->prepare(
            'UPDATE tournament_teams SET group_id = NULL, updated_at = :now
             WHERE organization_id = :org_id AND tournament_id = :tourn_id AND group_id = :gid AND team_id = :tid'
        )->execute([
            ':now'      => utc_now(),
            ':org_id'   => $organizationId,
            ':tourn_id' => $tournId,
            ':gid'      => (int) $group['id'],
            ':tid'      => (int) $team['id'],
        ]);

        Logger::audit('tournament.team_unassigned_group', 'tournament_teams', $tournId, null, [
            'team_uuid'  => $teamUuid,
            'group_uuid' => $groupUuid,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => "Team removed from {$group['name']}.", 'status_code' => 200];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $tourn
     */
    private function saveGroupQualificationRule(int $organizationId, array $tourn, string $groupUuid, int $qualifyCount, string $ruleNote): void
    {
        $rules = self::decodeRules($tourn['rules_json'] ?? null);
        $groupQual = isset($rules['group_qualification']) && is_array($rules['group_qualification'])
            ? $rules['group_qualification']
            : [];
        $groupQual[$groupUuid] = [
            'qualify_count' => $qualifyCount,
            'notes'         => $ruleNote,
        ];
        $rules['group_qualification'] = $groupQual;

        Database::connection()->prepare(
            'UPDATE tournaments SET rules_json = :rules, updated_at = :now WHERE organization_id = :org_id AND id = :id'
        )->execute([
            ':rules'  => json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':now'    => utc_now(),
            ':org_id' => $organizationId,
            ':id'     => (int) $tourn['id'],
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function decorateTournament(array $row): array
    {
        $rules = self::decodeRules($row['rules_json'] ?? null);
        $prize = isset($rules['prize_config']) && is_array($rules['prize_config']) ? $rules['prize_config'] : [];

        return [
            'uuid'                   => (string) ($row['uuid'] ?? ''),
            'name'                   => (string) ($row['name'] ?? ''),
            'slug'                   => (string) ($row['slug'] ?? ''),
            'short_name'             => $row['short_name'] ?? null,
            'season_label'           => $row['season_label'] ?? null,
            'format'                 => (string) ($row['format'] ?? 'league'),
            'format_label'           => self::ALLOWED_FORMATS[(string) ($row['format'] ?? 'league')] ?? 'League',
            'ball_type'              => (string) ($row['ball_type'] ?? 'leather'),
            'overs_per_innings'      => (int) ($row['overs_per_innings'] ?? 20),
            'balls_per_over'         => (int) ($row['balls_per_over'] ?? 6),
            'max_teams'              => (int) ($row['max_teams'] ?? 32),
            'wide_runs'              => (int) ($row['wide_runs'] ?? 1),
            'no_ball_runs'           => (int) ($row['no_ball_runs'] ?? 1),
            'free_hit_on_no_ball'    => (bool) ($row['free_hit_on_no_ball'] ?? true),
            'super_over_enabled'     => (bool) ($row['super_over_enabled'] ?? true),
            'points_win'             => (float) ($row['points_win'] ?? 2.0),
            'points_tie'             => (float) ($row['points_tie'] ?? 1.0),
            'points_no_result'       => (float) ($row['points_no_result'] ?? 1.0),
            'points_loss'            => (float) ($row['points_loss'] ?? 0.0),
            'nrr_all_out_full_quota' => (bool) ($row['nrr_all_out_full_quota'] ?? true),
            'visibility'             => (string) ($row['visibility'] ?? 'public'),
            'status'                 => (string) ($row['status'] ?? 'draft'),
            'start_date'             => $row['start_date'] ?? null,
            'end_date'               => $row['end_date'] ?? null,
            'registration_deadline'  => $rules['registration_deadline'] ?? null,
            'entry_fee'              => (float) ($rules['entry_fee'] ?? 0.0),
            'entry_fee_currency'     => (string) ($rules['entry_fee_currency'] ?? 'INR'),
            'custom_rules'           => (string) ($rules['custom_rules'] ?? ''),
            'prize_config'           => [
                'total_pool'  => (float) ($prize['total_pool'] ?? 0.0),
                'winner'      => (string) ($prize['winner'] ?? ''),
                'runner_up'   => (string) ($prize['runner_up'] ?? ''),
                'mvp'         => (string) ($prize['mvp'] ?? ''),
                'best_batter' => (string) ($prize['best_batter'] ?? ''),
                'best_bowler' => (string) ($prize['best_bowler'] ?? ''),
                'notes'       => (string) ($prize['notes'] ?? ''),
            ],
            'group_qualification'    => isset($rules['group_qualification']) && is_array($rules['group_qualification']) ? $rules['group_qualification'] : [],
            'logo_path'              => is_string($rules['logo_path'] ?? null) ? $rules['logo_path'] : null,
            'banner_path'            => is_string($row['banner_path'] ?? null) ? $row['banner_path'] : null,
            'description'            => $row['description'] ?? null,
            'teams_count'            => (int) ($row['teams_count'] ?? 0),
            'groups_count'           => (int) ($row['groups_count'] ?? 0),
            'stages_count'           => (int) ($row['stages_count'] ?? 0),
            'created_at'             => (string) ($row['created_at'] ?? ''),
            'updated_at'             => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @return array<string, mixed> */
    public static function decodeRules(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }

    public static function slugify(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return $slug !== '' ? mb_substr($slug, 0, 120) : 'tournament';
    }

    public static function normalizeDate(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $trimmed);
        if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
            return null;
        }
        return $trimmed;
    }

    private static function nullIfEmpty(string $value, int $maxLen): ?string
    {
        $trimmed = trim($value);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLen);
    }
}
