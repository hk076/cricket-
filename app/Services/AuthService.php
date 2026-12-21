<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Session;
use App\Core\Validator;
use App\Repositories\UserRepository;
use PDO;

/**
 * Identity-Only Authentication & User Management Service.
 *
 * Strictly handles:
 *   - User registration, login, logout, profile, email verification,
 *     password reset, session tracking, login history, and account status.
 *
 * Does NOT handle organization membership, roles, or organization permissions.
 */
final class AuthService
{
    public const ALLOWED_STATUSES = ['active', 'invited', 'suspended'];

    private UserRepository $users;

    public function __construct(?UserRepository $users = null)
    {
        $this->users = $users ?? new UserRepository();
    }

    public static function hashPassword(string $plainPassword): string
    {
        $algo = Config::get('security.password.algo', PASSWORD_BCRYPT);
        $options = (array) Config::get('security.password.options', ['cost' => 12]);
        return password_hash($plainPassword, $algo, $options);
    }

    public static function verifyPassword(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public static function generateToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function isStrongPassword(string $password): bool
    {
        $len = strlen($password);
        return $len >= 8 && $len <= 128;
    }

    /**
     * Register a new platform user identity.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string[]>, user?: array<string, mixed>, dev_verify_url?: string}
     */
    public function register(array $input, string $ip): array
    {
        $validator = new Validator();
        $valid = $validator->validate($input, [
            'full_name' => 'required|string|min:2|max:150',
            'email'     => 'required|email|max:191',
            'phone'     => 'string|max:30',
            'password'  => 'required|string|min:8|max:128',
        ]);

        $errors = $validator->errors();
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirmation'] ?? $password);

        if ($password !== '' && $password !== $confirm) {
            $errors['password_confirmation'][] = 'Password confirmation does not match.';
        }

        if (!$valid || $errors !== []) {
            return ['ok' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $errors];
        }

        $email = self::normalizeEmail((string) $input['email']);
        if ($this->users->emailExists($email)) {
            return [
                'ok'      => false,
                'message' => 'An account with this email already exists.',
                'errors'  => ['email' => ['An account with this email already exists.']],
            ];
        }

        $fullName = trim((string) $input['full_name']);
        $phone = isset($input['phone']) && trim((string) $input['phone']) !== ''
            ? trim((string) $input['phone'])
            : null;
        $hash = self::hashPassword($password);
        $uuid = self::generateUuidV4();

        $userId = $this->users->create($uuid, $fullName, $email, $phone, $hash);
        $verifyUrl = $this->createAndSendEmailVerification($userId, $email);

        Logger::audit('auth.register', 'users', $userId, null, [
            'email' => $email,
            'ip'    => mb_substr($ip, 0, 45),
        ], null, $userId);

        $result = [
            'ok'      => true,
            'message' => 'Account created successfully. Please verify your email address before signing in.',
            'user'    => $this->users->findPublicById($userId),
        ];

        if ($this->isLocalDebug()) {
            $result['dev_verify_url'] = $verifyUrl;
        }

        return $result;
    }

    /**
     * Authenticate a user by email and password, create DB-backed session, and rotate session ID.
     *
     * @return array{ok: bool, message: string, status_code: int, user?: array<string, mixed>, errors?: array<string, string[]>}
     */
    public function login(string $rawEmail, string $password, string $ip, string $userAgent): array
    {
        $validator = new Validator();
        if (!$validator->validate(['email' => $rawEmail, 'password' => $password], [
            'email'    => 'required|email|max:191',
            'password' => 'required|string|max:128',
        ])) {
            return [
                'ok'          => false,
                'message'     => 'Please provide a valid email and password.',
                'status_code' => 422,
                'errors'      => $validator->errors(),
            ];
        }

        $email = self::normalizeEmail($rawEmail);
        $user = $this->users->findForLoginByEmail($email);

        if (!$user || !self::verifyPassword($password, (string) $user['password_hash'])) {
            $this->recordLoginHistory($user ? (int) $user['id'] : null, $email, false, 'invalid_credentials', $ip, $userAgent);
            return [
                'ok'          => false,
                'message'     => 'Invalid email or password.',
                'status_code' => 401,
            ];
        }

        $userId = (int) $user['id'];
        if ((string) $user['status'] !== 'active') {
            $this->recordLoginHistory($userId, $email, false, 'account_' . $user['status'], $ip, $userAgent);
            return [
                'ok'          => false,
                'message'     => 'Your account is currently ' . (string) $user['status'] . '. Contact an administrator.',
                'status_code' => 403,
            ];
        }

        // Regenerate PHP session ID & rotate CSRF token to prevent session fixation
        Session::configure();
        Session::regenerate();
        Session::rotateCsrf();

        $rawSessionToken = self::generateToken(32);
        $tokenHash = self::hashToken($rawSessionToken);
        $lifetime = (int) Config::get('security.session.lifetime', 7200);
        $now = utc_now();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $lifetime);
        $deviceLabel = mb_substr($userAgent !== '' ? $userAgent : 'Web Browser', 0, 120);

        $stmt = Database::connection()->prepare(
            'INSERT INTO user_sessions
                (uuid, user_id, active_organization_id, session_token_hash, ip_address, user_agent, device_label, last_activity_at, expires_at, created_at)
             VALUES
                (:uuid, :user_id, NULL, :token_hash, :ip, :ua, :device, :last_activity, :expires_at, :created_at)'
        );
        $stmt->execute([
            ':uuid'          => self::generateUuidV4(),
            ':user_id'       => $userId,
            ':token_hash'    => $tokenHash,
            ':ip'            => mb_substr($ip, 0, 45),
            ':ua'            => mb_substr($userAgent, 0, 255),
            ':device'        => $deviceLabel,
            ':last_activity' => $now,
            ':expires_at'    => $expiresAt,
            ':created_at'    => $now,
        ]);

        // Store ONLY identity keys in session (never org permissions)
        Session::set('auth_user_id', $userId);
        Session::set('auth_user_uuid', (string) $user['uuid']);
        Session::set('auth_session_token', $rawSessionToken);
        Session::forget('auth_org_id');

        $this->users->recordLoginMetadata($userId, $ip);
        $this->recordLoginHistory($userId, $email, true, null, $ip, $userAgent);
        Logger::audit('auth.login', 'users', $userId, null, ['ip' => mb_substr($ip, 0, 45)], null, $userId);

        return [
            'ok'          => true,
            'message'     => 'Signed in successfully.',
            'status_code' => 200,
            'user'        => $this->users->findPublicById($userId),
        ];
    }

    public function logout(): void
    {
        $userId = Session::get('auth_user_id');
        $rawToken = Session::get('auth_session_token');

        if (is_int($userId) && $userId > 0 && is_string($rawToken) && $rawToken !== '') {
            $stmt = Database::connection()->prepare(
                'UPDATE user_sessions SET revoked_at = :now
                 WHERE user_id = :user_id AND session_token_hash = :hash AND revoked_at IS NULL'
            );
            $stmt->execute([
                ':now'     => utc_now(),
                ':user_id' => $userId,
                ':hash'    => self::hashToken($rawToken),
            ]);
            Logger::audit('auth.logout', 'users', $userId, null, null, null, $userId);
        }

        Session::destroy();
    }

    /** @return array<string, mixed>|null */
    public function currentUser(): ?array
    {
        $userId = Session::get('auth_user_id');
        if (!is_int($userId) || $userId <= 0) {
            return null;
        }
        return $this->users->findPublicById($userId);
    }

    public function createAndSendEmailVerification(int $userId, string $email): string
    {
        $rawToken = self::generateToken(32);
        $tokenHash = self::hashToken($rawToken);
        $ttl = (int) Config::get('security.auth.email_verify_ttl', 86400);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttl);

        // Invalidate prior unused verification tokens for this user
        $pdo = Database::connection();
        $inv = $pdo->prepare('UPDATE email_verifications SET verified_at = :now WHERE user_id = :user_id AND verified_at IS NULL');
        $inv->execute([':now' => utc_now(), ':user_id' => $userId]);

        $ins = $pdo->prepare(
            'INSERT INTO email_verifications (user_id, email, token_hash, expires_at, created_at)
             VALUES (:user_id, :email, :hash, :expires_at, :created_at)'
        );
        $ins->execute([
            ':user_id'    => $userId,
            ':email'      => $email,
            ':hash'       => $tokenHash,
            ':expires_at' => $expiresAt,
            ':created_at' => utc_now(),
        ]);

        $baseUrl = rtrim((string) Config::get('app.url', 'http://localhost'), '/');
        $verifyUrl = $baseUrl . '/verify-email?token=' . urlencode($rawToken);

        MailerService::sendPlainText(
            $email,
            'Verify your email — HK Cricket SaaS',
            "Please verify your email address by opening the link below (valid for 24 hours):\n\n{$verifyUrl}\n"
        );

        return $verifyUrl;
    }

    /** @return array{ok: bool, message: string} */
    public function verifyEmailToken(string $rawToken): array
    {
        $rawToken = trim($rawToken);
        if (strlen($rawToken) < 32) {
            return ['ok' => false, 'message' => 'Invalid verification link.'];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, user_id, expires_at, verified_at
             FROM email_verifications
             WHERE token_hash = :hash
             LIMIT 1'
        );
        $stmt->execute([':hash' => self::hashToken($rawToken)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['ok' => false, 'message' => 'Verification link is invalid or unknown.'];
        }
        if ($row['verified_at'] !== null) {
            return ['ok' => false, 'message' => 'This verification link has already been used.'];
        }
        if ((string) $row['expires_at'] <= utc_now()) {
            return ['ok' => false, 'message' => 'This verification link has expired. Please request a new one.'];
        }

        $userId = (int) $row['user_id'];
        Database::transaction(function (PDO $tx) use ($row, $userId): void {
            $u = $tx->prepare('UPDATE email_verifications SET verified_at = :now WHERE id = :id');
            $u->execute([':now' => utc_now(), ':id' => (int) $row['id']]);
            $this->users->markEmailVerified($userId);
        });

        Logger::audit('auth.email_verified', 'users', $userId, null, null, null, $userId);
        return ['ok' => true, 'message' => 'Your email address has been verified.'];
    }

    /**
     * Always returns a generic success message to prevent account enumeration.
     *
     * @return array{ok: bool, message: string, dev_reset_url?: string}
     */
    public function requestPasswordReset(string $rawEmail, string $ip): array
    {
        $email = self::normalizeEmail($rawEmail);
        $genericMsg = 'If an account matches that email, a password reset link has been sent.';

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => true, 'message' => $genericMsg];
        }

        $user = $this->users->findPublicByEmail($email);
        if (!$user || (string) $user['status'] !== 'active') {
            return ['ok' => true, 'message' => $genericMsg];
        }

        $userId = (int) $user['id'];
        $rawToken = self::generateToken(32);
        $tokenHash = self::hashToken($rawToken);
        $ttl = (int) Config::get('security.auth.password_reset_ttl', 1800);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttl);

        $pdo = Database::connection();
        $inv = $pdo->prepare('UPDATE password_resets SET used_at = :now WHERE user_id = :user_id AND used_at IS NULL');
        $inv->execute([':now' => utc_now(), ':user_id' => $userId]);

        $ins = $pdo->prepare(
            'INSERT INTO password_resets (user_id, email, token_hash, expires_at, requested_ip, created_at)
             VALUES (:user_id, :email, :hash, :expires_at, :ip, :created_at)'
        );
        $ins->execute([
            ':user_id'    => $userId,
            ':email'      => $email,
            ':hash'       => $tokenHash,
            ':expires_at' => $expiresAt,
            ':ip'         => mb_substr($ip, 0, 45),
            ':created_at' => utc_now(),
        ]);

        $baseUrl = rtrim((string) Config::get('app.url', 'http://localhost'), '/');
        $resetUrl = $baseUrl . '/reset-password?token=' . urlencode($rawToken);

        MailerService::sendPlainText(
            $email,
            'Reset your password — HK Cricket SaaS',
            "Use this link within 30 minutes to reset your password:\n\n{$resetUrl}\n\nIf you did not request this, ignore this email."
        );

        Logger::audit('auth.password_reset_requested', 'users', $userId, null, [
            'ip' => mb_substr($ip, 0, 45),
        ], null, $userId);

        $result = ['ok' => true, 'message' => $genericMsg];
        if ($this->isLocalDebug()) {
            $result['dev_reset_url'] = $resetUrl;
        }
        return $result;
    }

    /** @return array{ok: bool, message: string, errors?: array<string, string[]>} */
    public function resetPassword(string $rawToken, string $newPassword, string $confirmPassword): array
    {
        $rawToken = trim($rawToken);
        if (strlen($rawToken) < 32) {
            return ['ok' => false, 'message' => 'Invalid or missing password reset token.'];
        }

        if (!self::isStrongPassword($newPassword)) {
            return [
                'ok'      => false,
                'message' => 'Password must be between 8 and 128 characters.',
                'errors'  => ['password' => ['Password must be between 8 and 128 characters.']],
            ];
        }
        if ($newPassword !== $confirmPassword) {
            return [
                'ok'      => false,
                'message' => 'Password confirmation does not match.',
                'errors'  => ['password_confirmation' => ['Password confirmation does not match.']],
            ];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, user_id, expires_at, used_at FROM password_resets WHERE token_hash = :hash LIMIT 1'
        );
        $stmt->execute([':hash' => self::hashToken($rawToken)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['used_at'] !== null) {
            return ['ok' => false, 'message' => 'This password reset link is invalid or already used.'];
        }
        if ((string) $row['expires_at'] <= utc_now()) {
            return ['ok' => false, 'message' => 'This password reset link has expired. Please request a new one.'];
        }

        $userId = (int) $row['user_id'];
        $newHash = self::hashPassword($newPassword);
        Database::transaction(function (PDO $tx) use ($row, $userId, $newHash): void {
            $now = utc_now();
            $u = $tx->prepare('UPDATE password_resets SET used_at = :now WHERE id = :id');
            $u->execute([':now' => $now, ':id' => (int) $row['id']]);
            $this->users->updatePasswordHash($userId, $newHash);
            // Revoke all active sessions on password reset
            $rev = $tx->prepare('UPDATE user_sessions SET revoked_at = :now WHERE user_id = :user_id AND revoked_at IS NULL');
            $rev->execute([':now' => $now, ':user_id' => $userId]);
        });

        Logger::audit('auth.password_reset_completed', 'users', $userId, null, null, null, $userId);
        return ['ok' => true, 'message' => 'Password updated successfully. Please sign in with your new password.'];
    }

    /** @return array{ok: bool, message: string, errors?: array<string, string[]>} */
    public function updateProfile(int $userId, array $input): array
    {
        $validator = new Validator();
        if (!$validator->validate($input, [
            'full_name' => 'required|string|min:2|max:150',
            'phone'     => 'string|max:30',
        ])) {
            return ['ok' => false, 'message' => 'Please fix the validation errors.', 'errors' => $validator->errors()];
        }

        $before = $this->users->findPublicById($userId);
        $fullName = trim((string) $input['full_name']);
        $phone = isset($input['phone']) && trim((string) $input['phone']) !== ''
            ? trim((string) $input['phone'])
            : null;

        $this->users->updateProfile($userId, $fullName, $phone);
        Logger::audit('auth.profile_updated', 'users', $userId, [
            'full_name' => $before['full_name'] ?? null,
            'phone'     => $before['phone'] ?? null,
        ], [
            'full_name' => $fullName,
            'phone'     => $phone,
        ], null, $userId);

        return ['ok' => true, 'message' => 'Profile updated successfully.'];
    }

    /** @return array{ok: bool, message: string, errors?: array<string, string[]>} */
    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmPassword): array
    {
        $hash = $this->users->findPasswordHashById($userId);
        if ($hash === null || !self::verifyPassword($currentPassword, $hash)) {
            return [
                'ok'      => false,
                'message' => 'Current password is incorrect.',
                'errors'  => ['current_password' => ['Current password is incorrect.']],
            ];
        }
        if (!self::isStrongPassword($newPassword)) {
            return [
                'ok'      => false,
                'message' => 'New password must be between 8 and 128 characters.',
                'errors'  => ['new_password' => ['New password must be between 8 and 128 characters.']],
            ];
        }
        if ($newPassword !== $confirmPassword) {
            return [
                'ok'      => false,
                'message' => 'New password confirmation does not match.',
                'errors'  => ['new_password_confirmation' => ['Confirmation does not match.']],
            ];
        }

        $this->users->updatePasswordHash($userId, self::hashPassword($newPassword));
        $this->revokeOtherSessions($userId, (string) Session::get('auth_session_token', ''));
        Session::regenerate();
        Logger::audit('auth.password_changed', 'users', $userId, null, null, null, $userId);

        return ['ok' => true, 'message' => 'Password changed and other active sessions signed out.'];
    }

    /** @return array<int, array<string, mixed>> */
    public function getActiveSessions(int $userId): array
    {
        $currentHash = self::hashToken((string) Session::get('auth_session_token', ''));
        $stmt = Database::connection()->prepare(
            'SELECT uuid, ip_address, device_label, last_activity_at, expires_at, created_at,
                    CASE WHEN session_token_hash = :current_hash THEN 1 ELSE 0 END AS is_current
             FROM user_sessions
             WHERE user_id = :user_id
               AND revoked_at IS NULL
               AND expires_at > :now
             ORDER BY last_activity_at DESC'
        );
        $stmt->execute([
            ':user_id'      => $userId,
            ':current_hash' => $currentHash,
            ':now'          => utc_now(),
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function revokeSessionByUuid(int $userId, string $sessionUuid): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE user_sessions SET revoked_at = :now
             WHERE user_id = :user_id AND uuid = :uuid AND revoked_at IS NULL'
        );
        $stmt->execute([
            ':now'     => utc_now(),
            ':user_id' => $userId,
            ':uuid'    => $sessionUuid,
        ]);
        $revoked = $stmt->rowCount() > 0;
        if ($revoked) {
            Logger::audit('auth.session_revoked', 'user_sessions', null, null, ['session_uuid' => $sessionUuid], null, $userId);
        }
        return $revoked;
    }

    public function revokeOtherSessions(int $userId, string $currentRawToken): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE user_sessions SET revoked_at = :now
             WHERE user_id = :user_id AND session_token_hash <> :hash AND revoked_at IS NULL'
        );
        $stmt->execute([
            ':now'     => utc_now(),
            ':user_id' => $userId,
            ':hash'    => self::hashToken($currentRawToken),
        ]);
        return $stmt->rowCount();
    }

    /** @return array<int, array<string, mixed>> */
    public function getLoginHistory(int $userId, int $limit = 15): array
    {
        $safeLimit = max(1, min(50, $limit));
        $stmt = Database::connection()->prepare(
            'SELECT email_attempted, succeeded, failure_reason, ip_address, user_agent, created_at
             FROM login_history
             WHERE user_id = :user_id
             ORDER BY created_at DESC
             LIMIT ' . $safeLimit
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Account Status Management (active | invited | suspended).
     * Automatically revokes all sessions when suspended.
     */
    public function setAccountStatus(int $targetUserId, string $newStatus, int $actorUserId): bool
    {
        if (!in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid account status.');
        }

        $before = $this->users->findPublicById($targetUserId);
        if (!$before) {
            return false;
        }

        $this->users->updateStatus($targetUserId, $newStatus);
        if ($newStatus !== 'active') {
            $stmt = Database::connection()->prepare(
                'UPDATE user_sessions SET revoked_at = :now WHERE user_id = :user_id AND revoked_at IS NULL'
            );
            $stmt->execute([':now' => utc_now(), ':user_id' => $targetUserId]);
        }

        Logger::audit('auth.account_status_changed', 'users', $targetUserId, [
            'status' => $before['status'],
        ], [
            'status' => $newStatus,
        ], null, $actorUserId);

        return true;
    }

    private function recordLoginHistory(
        ?int $userId,
        string $emailAttempted,
        bool $succeeded,
        ?string $failureReason,
        string $ip,
        string $userAgent
    ): void {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO login_history (user_id, email_attempted, succeeded, failure_reason, ip_address, user_agent, created_at)
                 VALUES (:user_id, :email, :succeeded, :reason, :ip, :ua, :created_at)'
            );
            $stmt->execute([
                ':user_id'    => $userId,
                ':email'      => mb_substr($emailAttempted, 0, 191),
                ':succeeded'  => $succeeded ? 1 : 0,
                ':reason'     => $failureReason !== null ? mb_substr($failureReason, 0, 80) : null,
                ':ip'         => mb_substr($ip, 0, 45),
                ':ua'         => mb_substr($userAgent, 0, 255),
                ':created_at' => utc_now(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Failed to record login history', ['error' => $e->getMessage()]);
        }
    }

    private function isLocalDebug(): bool
    {
        return (string) Config::get('app.env', 'production') === 'local'
            && (bool) Config::get('app.debug', false) === true;
    }
}
