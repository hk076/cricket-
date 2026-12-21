<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Data Access Layer for users table.
 * Public queries NEVER select password_hash.
 */
final class UserRepository
{
    private const PUBLIC_COLUMNS = 'id, uuid, full_name, email, email_verified_at, phone, status, last_login_at, last_login_ip, created_at, updated_at';

    /** @return array<string, mixed>|null */
    public function findPublicById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findPublicByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Internal authentication lookup — MUST NEVER be returned directly to clients.
     *
     * @return array<string, mixed>|null
     */
    public function findForLoginByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, full_name, email, email_verified_at, password_hash, status
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findPasswordHashById(int $id): ?string
    {
        $stmt = Database::connection()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(string $uuid, string $fullName, string $email, ?string $phone, string $passwordHash): int
    {
        $now = utc_now();
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (uuid, full_name, email, phone, password_hash, is_super_admin, status, created_at, updated_at)
             VALUES (:uuid, :full_name, :email, :phone, :password_hash, 0, \'active\', :created_at, :updated_at)'
        );
        $stmt->execute([
            ':uuid'          => $uuid,
            ':full_name'     => $fullName,
            ':email'         => $email,
            ':phone'         => $phone,
            ':password_hash' => $passwordHash,
            ':created_at'    => $now,
            ':updated_at'    => $now,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    public function updateProfile(int $userId, string $fullName, ?string $phone): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET full_name = :full_name, phone = :phone, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':full_name'  => $fullName,
            ':phone'      => $phone,
            ':updated_at' => utc_now(),
            ':id'         => $userId,
        ]);
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET password_hash = :hash, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':hash'       => $passwordHash,
            ':updated_at' => utc_now(),
            ':id'         => $userId,
        ]);
    }

    public function markEmailVerified(int $userId): void
    {
        $now = utc_now();
        $stmt = Database::connection()->prepare(
            'UPDATE users SET email_verified_at = :verified_at, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':verified_at' => $now,
            ':updated_at'  => $now,
            ':id'          => $userId,
        ]);
    }

    public function recordLoginMetadata(int $userId, string $ip): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET last_login_at = :at, last_login_ip = :ip WHERE id = :id'
        );
        $stmt->execute([
            ':at' => utc_now(),
            ':ip' => mb_substr($ip, 0, 45),
            ':id' => $userId,
        ]);
    }

    public function updateStatus(int $userId, string $status): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET status = :status, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':status'     => $status,
            ':updated_at' => utc_now(),
            ':id'         => $userId,
        ]);
    }
}
