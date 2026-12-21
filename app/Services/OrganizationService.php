<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Session;
use App\Core\Validator;
use App\Repositories\OrganizationRepository;
use PDO;

/**
 * Multi-Tenant Organization & Membership Service.
 *
 * Strictly enforces:
 *   - Server-verified organization_id (never client input)
 *   - Active organization membership checks before switching
 *   - Separation of platform roles from organization roles
 *   - Audit logging for sensitive administrative actions
 */
final class OrganizationService
{
    public const ALLOWED_ORG_STATUSES = ['active', 'suspended', 'pending', 'archived'];
    private const MAX_LOGO_BYTES = 2 * 1024 * 1024; // 2 MB
    private const ALLOWED_LOGO_MIMES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private OrganizationRepository $orgs;

    public function __construct(?OrganizationRepository $orgs = null)
    {
        $this->orgs = $orgs ?? new OrganizationRepository();
    }

    public function repository(): OrganizationRepository
    {
        return $this->orgs;
    }

    public static function slugify(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }

    /**
     * Create a new organization and assign the creator as org_owner atomically.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string[]>, organization?: array<string, mixed>}
     */
    public function createOrganization(int $creatorUserId, array $input): array
    {
        $validator = new Validator();
        $valid = $validator->validate($input, [
            'name'     => 'required|string|min:3|max:150',
            'email'    => 'email|max:191',
            'phone'    => 'string|max:30',
            'timezone' => 'string|max:64',
        ]);
        $errors = $validator->errors();

        $timezone = trim((string) ($input['timezone'] ?? 'Asia/Kolkata'));
        if ($timezone === '') {
            $timezone = 'Asia/Kolkata';
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $errors['timezone'][] = 'Please select a valid timezone.';
        }

        if (!$valid || $errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        $name = trim((string) $input['name']);
        $baseSlug = self::slugify($name);
        if ($baseSlug === '') {
            $baseSlug = 'org';
        }
        $slug = $baseSlug;
        $counter = 1;
        while ($this->orgs->slugExists($slug)) {
            $counter++;
            $slug = $baseSlug . '-' . $counter;
        }

        $ownerRole = $this->orgs->findOrgRoleBySlug('org_owner');
        if (!$ownerRole) {
            return ['ok' => false, 'message' => 'Role catalog is not initialized. Run seed 003_phase3_roles_and_permissions.sql.'];
        }

        $email = isset($input['email']) && trim((string) $input['email']) !== '' ? trim((string) $input['email']) : null;
        $phone = isset($input['phone']) && trim((string) $input['phone']) !== '' ? trim((string) $input['phone']) : null;
        $orgUuid = AuthService::generateUuidV4();
        $memberUuid = AuthService::generateUuidV4();
        $now = utc_now();

        $orgId = Database::transaction(static function (PDO $tx) use ($orgUuid, $name, $slug, $email, $phone, $timezone, $memberUuid, $creatorUserId, $ownerRole, $now): int {
            $insOrg = $tx->prepare(
                'INSERT INTO organizations (uuid, name, slug, email, phone, timezone, status, settings_json, created_at, updated_at)
                 VALUES (:uuid, :name, :slug, :email, :phone, :timezone, \'active\', :settings, :created_at, :updated_at)'
            );
            $insOrg->execute([
                ':uuid'       => $orgUuid,
                ':name'       => $name,
                ':slug'       => $slug,
                ':email'      => $email,
                ':phone'      => $phone,
                ':timezone'   => $timezone,
                ':settings'   => json_encode(['public_portal_enabled' => true], JSON_UNESCAPED_SLASHES),
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
            $newOrgId = (int) $tx->lastInsertId();

            $insMem = $tx->prepare(
                'INSERT INTO organization_members (uuid, organization_id, user_id, role_id, status, joined_at, created_at, updated_at)
                 VALUES (:uuid, :org_id, :user_id, :role_id, \'active\', :joined_at, :created_at, :updated_at)'
            );
            $insMem->execute([
                ':uuid'       => $memberUuid,
                ':org_id'     => $newOrgId,
                ':user_id'    => $creatorUserId,
                ':role_id'    => (int) $ownerRole['id'],
                ':joined_at'  => $now,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            return $newOrgId;
        });

        // Switch authenticated user cleanly into their newly created organization
        $this->applyActiveOrgSession($creatorUserId, $orgId, $orgUuid, $name);

        Logger::audit('org.created', 'organizations', $orgId, null, [
            'name'     => $name,
            'slug'     => $slug,
            'timezone' => $timezone,
        ], $orgId, $creatorUserId);

        return [
            'ok'           => true,
            'message'      => 'Organization created successfully.',
            'organization' => $this->orgs->findByIdScoped($orgId),
        ];
    }

    /**
     * Switch active organization strictly after verifying active membership in MySQL.
     *
     * @return array{ok: bool, message: string, status_code: int, organization?: array<string, mixed>}
     */
    public function switchOrganization(int $userId, string $organizationUuid): array
    {
        $organizationUuid = trim($organizationUuid);
        if ($organizationUuid === '') {
            return ['ok' => false, 'message' => 'Organization identifier is required.', 'status_code' => 422];
        }

        $stmt = Database::connection()->prepare(
            'SELECT o.id, o.uuid, o.name, o.slug, o.status AS org_status, r.slug AS role_slug
             FROM organization_members om
             INNER JOIN organizations o ON o.id = om.organization_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.user_id = :user_id
               AND o.uuid = :org_uuid
               AND om.status = \'active\'
               AND r.scope = \'organization\'
             LIMIT 1'
        );
        $stmt->execute([
            ':user_id'  => $userId,
            ':org_uuid' => $organizationUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || (string) $row['org_status'] !== 'active') {
            Logger::audit('org.switch_denied', 'organizations', null, null, [
                'attempted_org_uuid' => $organizationUuid,
            ], null, $userId);
            return [
                'ok'          => false,
                'message'     => 'Unauthorized organization switch attempt denied.',
                'status_code' => 403,
            ];
        }

        $this->applyActiveOrgSession($userId, (int) $row['id'], (string) $row['uuid'], (string) $row['name']);
        Logger::audit('org.switched', 'organizations', (int) $row['id'], null, [
            'role' => (string) $row['role_slug'],
        ], (int) $row['id'], $userId);

        return [
            'ok'           => true,
            'message'      => 'Switched to ' . (string) $row['name'] . '.',
            'status_code'  => 200,
            'organization' => $this->orgs->findByIdScoped((int) $row['id']),
        ];
    }

    /**
     * Update organization profile & settings strictly within verified $organizationId.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string[]>}
     */
    public function updateProfileAndSettings(int $organizationId, array $input, int $actorUserId): array
    {
        $validator = new Validator();
        $valid = $validator->validate($input, [
            'name'     => 'required|string|min:3|max:150',
            'email'    => 'email|max:191',
            'phone'    => 'string|max:30',
            'timezone' => 'required|string|max:64',
        ]);
        $errors = $validator->errors();

        $timezone = trim((string) ($input['timezone'] ?? ''));
        if ($timezone !== '' && !in_array($timezone, timezone_identifiers_list(), true)) {
            $errors['timezone'][] = 'Please select a valid timezone.';
        }

        if (!$valid || $errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        $before = $this->orgs->findByIdScoped($organizationId);
        if (!$before) {
            return ['ok' => false, 'message' => 'Organization not found.'];
        }

        $name = trim((string) $input['name']);
        $email = isset($input['email']) && trim((string) $input['email']) !== '' ? trim((string) $input['email']) : null;
        $phone = isset($input['phone']) && trim((string) $input['phone']) !== '' ? trim((string) $input['phone']) : null;

        $settings = [
            'public_portal_enabled' => !empty($input['public_portal_enabled']),
            'default_ball_type'     => in_array((string) ($input['default_ball_type'] ?? 'leather'), ['tennis', 'leather', 'soft_ball', 'other'], true)
                ? (string) ($input['default_ball_type'] ?? 'leather')
                : 'leather',
        ];

        $stmt = Database::connection()->prepare(
            'UPDATE organizations
             SET name = :name, email = :email, phone = :phone, timezone = :timezone,
                 settings_json = :settings, updated_at = :updated_at
             WHERE id = :org_id'
        );
        $stmt->execute([
            ':name'       => $name,
            ':email'      => $email,
            ':phone'      => $phone,
            ':timezone'   => $timezone,
            ':settings'   => json_encode($settings, JSON_UNESCAPED_SLASHES),
            ':updated_at' => utc_now(),
            ':org_id'     => $organizationId,
        ]);

        Session::set('auth_org_name', $name);
        Logger::audit('org.settings_updated', 'organizations', $organizationId, [
            'name'     => $before['name'],
            'timezone' => $before['timezone'],
        ], [
            'name'     => $name,
            'timezone' => $timezone,
            'settings' => $settings,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Organization profile and settings updated.'];
    }

    /**
     * Hardened organization logo upload (MIME verified, max 2MB, randomized filename, no SVG/PHP).
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, logo_path?: string}
     */
    public function uploadLogo(int $organizationId, array $file, int $actorUserId): array
    {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Please choose a valid image file to upload.'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_LOGO_BYTES) {
            return ['ok' => false, 'message' => 'Logo image must be smaller than 2 MB.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Invalid uploaded file.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (!array_key_exists($mime, self::ALLOWED_LOGO_MIMES)) {
            return ['ok' => false, 'message' => 'Only PNG, JPEG, and WebP logos are allowed.'];
        }

        $ext = self::ALLOWED_LOGO_MIMES[$mime];
        $filename = 'org-' . $organizationId . '-' . bin2hex(random_bytes(12)) . '.' . $ext;
        $targetDir = base_path('public/uploads/org-logos');
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0750, true);
        }
        $realDir = realpath($targetDir);
        if ($realDir === false) {
            return ['ok' => false, 'message' => 'Upload directory is not accessible.'];
        }

        $destPath = $realDir . DIRECTORY_SEPARATOR . $filename;
        if (!str_starts_with($destPath, $realDir . DIRECTORY_SEPARATOR)) {
            return ['ok' => false, 'message' => 'Invalid upload path.'];
        }

        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['ok' => false, 'message' => 'Failed to save logo file.'];
        }

        $publicPath = '/uploads/org-logos/' . $filename;
        $checksum = hash_file('sha256', $destPath) ?: null;
        $origName = mb_substr(basename((string) ($file['name'] ?? $filename)), 0, 255);

        Database::transaction(static function (PDO $tx) use ($organizationId, $actorUserId, $publicPath, $origName, $mime, $size, $checksum): void {
            $now = utc_now();
            $m = $tx->prepare(
                'INSERT INTO media_files (uuid, organization_id, uploaded_by_user_id, purpose, storage_disk, storage_path, original_filename, mime_type, file_size_bytes, sha256_checksum, visibility, created_at, updated_at)
                 VALUES (:uuid, :org_id, :user_id, \'org_logo\', \'local\', :path, :orig, :mime, :size, :checksum, \'public\', :created_at, :updated_at)'
            );
            $m->execute([
                ':uuid'       => AuthService::generateUuidV4(),
                ':org_id'     => $organizationId,
                ':user_id'    => $actorUserId,
                ':path'       => $publicPath,
                ':orig'       => $origName,
                ':mime'       => $mime,
                ':size'       => $size,
                ':checksum'   => $checksum,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $u = $tx->prepare('UPDATE organizations SET logo_path = :logo, updated_at = :updated_at WHERE id = :org_id');
            $u->execute([':logo' => $publicPath, ':updated_at' => $now, ':org_id' => $organizationId]);
        });

        Logger::audit('org.logo_updated', 'organizations', $organizationId, null, ['logo_path' => $publicPath], $organizationId, $actorUserId);
        return ['ok' => true, 'message' => 'Organization logo updated.', 'logo_path' => $publicPath];
    }

    /**
     * Invite a user into the verified organization using an organization-scoped role ONLY.
     *
     * @return array{ok: bool, message: string, dev_invite_url?: string}
     */
    public function inviteUser(int $organizationId, string $rawEmail, string $roleSlug, int $actorUserId): array
    {
        $email = AuthService::normalizeEmail($rawEmail);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'message' => 'Please enter a valid email address.'];
        }

        $role = $this->orgs->findOrgRoleBySlug(trim($roleSlug));
        if (!$role || !TenantAuthorizationGuard::canAssignOrganizationRole((string) $role['slug'], (string) $role['scope'])) {
            return ['ok' => false, 'message' => 'Invalid organization role selected.'];
        }

        $org = $this->orgs->findByIdScoped($organizationId);
        if (!$org) {
            return ['ok' => false, 'message' => 'Organization not found.'];
        }

        $rawToken = AuthService::generateToken(32);
        $tokenHash = AuthService::hashToken($rawToken);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 72 * 3600);
        $now = utc_now();

        $pdo = Database::connection();
        $inv = $pdo->prepare(
            'INSERT INTO organization_invitations (uuid, organization_id, email, role_id, token_hash, invited_by_user_id, expires_at, created_at, updated_at)
             VALUES (:uuid, :org_id, :email, :role_id, :hash, :actor, :expires_at, :created_at, :updated_at)'
        );
        $inv->execute([
            ':uuid'       => AuthService::generateUuidV4(),
            ':org_id'     => $organizationId,
            ':email'      => $email,
            ':role_id'    => (int) $role['id'],
            ':hash'       => $tokenHash,
            ':actor'      => $actorUserId,
            ':expires_at' => $expiresAt,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $baseUrl = rtrim((string) Config::get('app.url', 'http://localhost'), '/');
        $inviteUrl = $baseUrl . '/organizations/invitations/accept?token=' . urlencode($rawToken);

        MailerService::sendPlainText(
            $email,
            'Invitation to join ' . (string) $org['name'],
            "You have been invited to join {$org['name']} as {$role['name']}.\n\nAccept within 72 hours:\n{$inviteUrl}\n"
        );

        Logger::audit('org.member_invited', 'organization_invitations', null, null, [
            'email' => $email,
            'role'  => (string) $role['slug'],
        ], $organizationId, $actorUserId);

        $res = ['ok' => true, 'message' => 'Invitation created for ' . $email . '.'];
        if ((string) Config::get('app.env') === 'local' && (bool) Config::get('app.debug')) {
            $res['dev_invite_url'] = $inviteUrl;
        }
        return $res;
    }

    /** @return array{ok: bool, message: string} */
    public function acceptInvitation(string $rawToken, int $userId, string $userEmail): array
    {
        $rawToken = trim($rawToken);
        if (strlen($rawToken) < 32) {
            return ['ok' => false, 'message' => 'Invalid invitation token.'];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT i.id, i.organization_id, i.email, i.role_id, i.expires_at, i.accepted_at, i.revoked_at,
                    o.uuid AS org_uuid, o.name AS org_name, o.status AS org_status
             FROM organization_invitations i
             INNER JOIN organizations o ON o.id = i.organization_id
             WHERE i.token_hash = :hash
             LIMIT 1'
        );
        $stmt->execute([':hash' => AuthService::hashToken($rawToken)]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inv || $inv['accepted_at'] !== null || $inv['revoked_at'] !== null) {
            return ['ok' => false, 'message' => 'Invitation is invalid or has already been used.'];
        }
        if ((string) $inv['expires_at'] <= utc_now()) {
            return ['ok' => false, 'message' => 'This invitation has expired.'];
        }
        if ((string) $inv['org_status'] !== 'active') {
            return ['ok' => false, 'message' => 'This organization is currently unavailable.'];
        }
        if (AuthService::normalizeEmail($userEmail) !== AuthService::normalizeEmail((string) $inv['email'])) {
            return ['ok' => false, 'message' => 'This invitation was sent to a different email address.'];
        }

        $orgId = (int) $inv['organization_id'];
        $now = utc_now();

        Database::transaction(static function (PDO $tx) use ($inv, $orgId, $userId, $now): void {
            $upsert = $tx->prepare(
                'INSERT INTO organization_members (uuid, organization_id, user_id, role_id, status, joined_at, created_at, updated_at)
                 VALUES (:uuid, :org_id, :user_id, :role_id, \'active\', :joined_at, :created_at, :updated_at)
                 ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), status = \'active\', updated_at = VALUES(updated_at)'
            );
            $upsert->execute([
                ':uuid'       => AuthService::generateUuidV4(),
                ':org_id'     => $orgId,
                ':user_id'    => $userId,
                ':role_id'    => (int) $inv['role_id'],
                ':joined_at'  => $now,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $mark = $tx->prepare('UPDATE organization_invitations SET accepted_at = :now, updated_at = :now WHERE id = :id');
            $mark->execute([':now' => $now, ':id' => (int) $inv['id']]);
        });

        $this->applyActiveOrgSession($userId, $orgId, (string) $inv['org_uuid'], (string) $inv['org_name']);
        Logger::audit('org.invitation_accepted', 'organization_members', null, null, ['user_id' => $userId], $orgId, $userId);

        return ['ok' => true, 'message' => 'You have joined ' . (string) $inv['org_name'] . '.'];
    }

    /**
     * Assign an organization-scoped role strictly scoped by $organizationId (blocks IDOR).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function assignMemberRole(int $organizationId, string $memberUuid, string $roleSlug, int $actorUserId): array
    {
        $member = $this->orgs->findMemberByUuid($organizationId, $memberUuid);
        if (!$member) {
            return ['ok' => false, 'message' => 'Member not found in this organization.', 'status_code' => 404];
        }

        $role = $this->orgs->findOrgRoleBySlug(trim($roleSlug));
        if (!$role || !TenantAuthorizationGuard::canAssignOrganizationRole((string) $role['slug'], (string) $role['scope'])) {
            return ['ok' => false, 'message' => 'Invalid organization role selected.', 'status_code' => 422];
        }

        if ((string) $member['role_slug'] === 'org_owner' && (string) $role['slug'] !== 'org_owner' && $this->orgs->countActiveOwners($organizationId) <= 1) {
            return ['ok' => false, 'message' => 'Cannot demote the last active Organization Owner.', 'status_code' => 422];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE organization_members SET role_id = :role_id, updated_at = :updated_at
             WHERE id = :id AND organization_id = :org_id'
        );
        $stmt->execute([
            ':role_id'    => (int) $role['id'],
            ':updated_at' => utc_now(),
            ':id'         => (int) $member['id'],
            ':org_id'     => $organizationId,
        ]);

        Logger::audit('org.member_role_changed', 'organization_members', (int) $member['id'], [
            'role' => (string) $member['role_slug'],
        ], [
            'role' => (string) $role['slug'],
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Member role updated.', 'status_code' => 200];
    }

    /**
     * Remove a member strictly within $organizationId (blocks IDOR & last-owner removal).
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function removeMember(int $organizationId, string $memberUuid, int $actorUserId): array
    {
        $member = $this->orgs->findMemberByUuid($organizationId, $memberUuid);
        if (!$member) {
            return ['ok' => false, 'message' => 'Member not found in this organization.', 'status_code' => 404];
        }

        if ((string) $member['role_slug'] === 'org_owner' && $this->orgs->countActiveOwners($organizationId) <= 1) {
            return ['ok' => false, 'message' => 'Cannot remove the last active Organization Owner.', 'status_code' => 422];
        }

        Database::transaction(static function (PDO $tx) use ($member, $organizationId): void {
            $del = $tx->prepare(
                'DELETE FROM organization_members WHERE id = :id AND organization_id = :org_id'
            );
            $del->execute([':id' => (int) $member['id'], ':org_id' => $organizationId]);

            // Clear active_organization_id in user_sessions for removed member
            $clr = $tx->prepare(
                'UPDATE user_sessions SET active_organization_id = NULL
                 WHERE user_id = :user_id AND active_organization_id = :org_id'
            );
            $clr->execute([':user_id' => (int) $member['user_id'], ':org_id' => $organizationId]);
        });

        Logger::audit('org.member_removed', 'organization_members', (int) $member['id'], [
            'user_id' => (int) $member['user_id'],
            'role'    => (string) $member['role_slug'],
        ], null, $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Member removed from organization.', 'status_code' => 200];
    }

    /**
     * Platform Super Admin ONLY: change organization status.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function setOrganizationStatus(string $organizationUuid, string $newStatus, int $platformAdminUserId): array
    {
        if (!in_array($newStatus, self::ALLOWED_ORG_STATUSES, true)) {
            return ['ok' => false, 'message' => 'Invalid organization status.', 'status_code' => 422];
        }

        $org = $this->orgs->findByUuidForPlatform($organizationUuid);
        if (!$org) {
            return ['ok' => false, 'message' => 'Organization not found.', 'status_code' => 404];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE organizations SET status = :status, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':status'     => $newStatus,
            ':updated_at' => utc_now(),
            ':id'         => (int) $org['id'],
        ]);

        Logger::audit('platform.org_status_changed', 'organizations', (int) $org['id'], [
            'status' => (string) $org['status'],
        ], [
            'status' => $newStatus,
        ], (int) $org['id'], $platformAdminUserId);

        return ['ok' => true, 'message' => 'Organization status updated to ' . $newStatus . '.', 'status_code' => 200];
    }

    private function applyActiveOrgSession(int $userId, int $orgId, string $orgUuid, string $orgName): void
    {
        Session::set('auth_org_id', $orgId);
        Session::set('auth_org_uuid', $orgUuid);
        Session::set('auth_org_name', $orgName);
        Session::rotateCsrf();

        $rawToken = (string) Session::get('auth_session_token', '');
        if ($rawToken !== '') {
            $stmt = Database::connection()->prepare(
                'UPDATE user_sessions SET active_organization_id = :org_id
                 WHERE user_id = :user_id AND session_token_hash = :hash'
            );
            $stmt->execute([
                ':org_id'  => $orgId,
                ':user_id' => $userId,
                ':hash'    => AuthService::hashToken($rawToken),
            ]);
        }
    }
}
