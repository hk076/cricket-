<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Server-Verified Authenticated Tenant Context.
 * Strictly separates platform-level permissions (platform.*) from
 * organization-level permissions.
 *
 * NEVER populate organizationId from client URL, GET, POST, or JS input.
 */
final class TenantContext
{
    private static ?int $userId = null;
    private static ?int $organizationId = null;
    private static ?string $organizationUuid = null;
    private static ?string $organizationName = null;
    private static ?string $roleSlug = null;
    private static bool $isSuperAdmin = false;
    /** @var string[] */
    private static array $permissions = [];

    /** @param string[] $permissions */
    public static function set(
        int $userId,
        ?int $organizationId,
        string $roleSlug,
        bool $isSuperAdmin,
        array $permissions,
        ?string $organizationUuid = null,
        ?string $organizationName = null,
    ): void {
        self::$userId = $userId;
        self::$organizationId = $organizationId;
        self::$organizationUuid = $organizationUuid;
        self::$organizationName = $organizationName;
        self::$roleSlug = $roleSlug;
        self::$isSuperAdmin = $isSuperAdmin;
        self::$permissions = array_values(array_unique($permissions));
    }

    public static function clear(): void
    {
        self::$userId = null;
        self::$organizationId = null;
        self::$organizationUuid = null;
        self::$organizationName = null;
        self::$roleSlug = null;
        self::$isSuperAdmin = false;
        self::$permissions = [];
    }

    public static function userId(): ?int
    {
        return self::$userId;
    }

    public static function organizationId(): ?int
    {
        return self::$organizationId;
    }

    public static function organizationUuid(): ?string
    {
        return self::$organizationUuid;
    }

    public static function organizationName(): ?string
    {
        return self::$organizationName;
    }

    public static function requireOrganizationId(): int
    {
        if (self::$organizationId === null || self::$organizationId <= 0) {
            throw new RuntimeException('Verified tenant organization context is required.');
        }
        return self::$organizationId;
    }

    public static function roleSlug(): ?string
    {
        return self::$roleSlug;
    }

    public static function isSuperAdmin(): bool
    {
        return self::$isSuperAdmin;
    }

    /**
     * Checks organization-level permissions ONLY (never grants platform.* permissions).
     */
    public static function hasPermission(string $permission): bool
    {
        if (str_starts_with($permission, 'platform.')) {
            return self::hasPlatformPermission($permission);
        }
        if (self::$organizationId === null || self::$organizationId <= 0) {
            return false;
        }
        return in_array($permission, self::$permissions, true);
    }

    /**
     * Checks platform-level permissions strictly for DB-verified Platform Super Admins.
     */
    public static function hasPlatformPermission(string $permission): bool
    {
        if (!self::$isSuperAdmin || !str_starts_with($permission, 'platform.')) {
            return false;
        }
        return true;
    }
}
