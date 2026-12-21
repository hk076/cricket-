<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\TenantContext;

/**
 * Reusable Multi-Tenant Authorization Guard.
 * Enforces that any record belonging to $recordOrganizationId can ONLY be
 * accessed when it matches the server-verified TenantContext::organizationId().
 */
final class TenantAuthorizationGuard
{
    public static function assertSameTenant(int $recordOrganizationId): void
    {
        $verifiedOrgId = TenantContext::requireOrganizationId();
        if ($recordOrganizationId <= 0 || $recordOrganizationId !== $verifiedOrgId) {
            throw new \RuntimeException('Forbidden: cross-tenant record access denied.');
        }
    }

    public static function canAssignOrganizationRole(string $roleSlug, string $roleScope): bool
    {
        return $roleScope === 'organization' && $roleSlug !== 'super_admin';
    }

    /**
     * Explicitly ignore any client-supplied organization_id and return the
     * server-verified organization ID from TenantContext.
     */
    public static function verifiedOrgIdIgnoringClientInput(array $clientInput): int
    {
        unset($clientInput['organization_id'], $clientInput['org_id']);
        return TenantContext::requireOrganizationId();
    }
}
