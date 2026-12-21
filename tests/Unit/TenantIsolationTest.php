<?php

declare(strict_types=1);

use App\Core\TenantContext;
use App\Services\OrganizationService;
use App\Services\TenantAuthorizationGuard;

// 1. Unauthenticated / missing tenant context must reject org access
TenantContext::clear();
assertTrue(!TenantContext::hasPermission('org.settings.manage'), 'Missing tenant context denies org permissions');
assertTrue(!TenantContext::hasPlatformPermission('platform.organizations.manage'), 'Non-super-admin denies platform permissions');

// 2. Organization Owner (Org A = 101) has org permissions ONLY, NEVER platform permissions
TenantContext::set(10, 101, 'org_owner', false, ['org.profile.view', 'org.settings.manage', 'org.members.manage'], 'uuid-a', 'Org A');
assertTrue(TenantContext::hasPermission('org.settings.manage'), 'Org Owner has org.settings.manage inside Org A');
assertTrue(!TenantContext::hasPermission('platform.organizations.manage'), 'Org Owner CANNOT hold platform permissions');
assertTrue(!TenantContext::hasPlatformPermission('platform.organizations.status'), 'Org Owner denied platform.organizations.status');

// 3. Same-tenant guard accepts Org A record (101) and REJECTS Org B record (202)
$sameOk = false;
try {
    TenantAuthorizationGuard::assertSameTenant(101);
    $sameOk = true;
} catch (RuntimeException) {
    $sameOk = false;
}
assertTrue($sameOk, 'Org A context can access Org A record (101)');

$crossBlocked = false;
try {
    TenantAuthorizationGuard::assertSameTenant(202);
} catch (RuntimeException) {
    $crossBlocked = true;
}
assertTrue($crossBlocked, 'Org A context MUST REJECT Org B record (202)');

// 4. Client-supplied organization_id spoofing MUST be ignored
$verified = TenantAuthorizationGuard::verifiedOrgIdIgnoringClientInput(['organization_id' => 202, 'org_id' => 999]);
assertSame(101, $verified, 'Spoofed client organization_id is ignored in favor of TenantContext');

// 5. Platform Super Admin without active org has platform permissions, NOT implicit org permissions
TenantContext::set(1, null, 'super_admin', true, []);
assertTrue(TenantContext::hasPlatformPermission('platform.organizations.manage'), 'Super Admin has platform.organizations.manage');
assertTrue(!TenantContext::hasPermission('org.settings.manage'), 'Super Admin without org context does not bypass org permission checks');

// 6. Platform role slug MUST be blocked from org membership assignment
assertTrue(!TenantAuthorizationGuard::canAssignOrganizationRole('super_admin', 'platform'), 'Cannot assign super_admin role inside organization');
assertTrue(TenantAuthorizationGuard::canAssignOrganizationRole('scorer', 'organization'), 'Can assign organization-scoped scorer role');

// 7. Slug helper sanity
assertSame('runija-cricket-club', OrganizationService::slugify('Runija Cricket Club!'), 'Slugify normalizes organization names');

TenantContext::clear();
