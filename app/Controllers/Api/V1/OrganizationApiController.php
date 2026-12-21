<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\OrganizationService;

/**
 * Multi-Tenant Organization & Platform REST API (/api/v1/*).
 * NEVER reads organization_id from URL, GET, POST, or JSON body.
 */
final class OrganizationApiController
{
    private OrganizationService $orgs;

    public function __construct()
    {
        $this->orgs = new OrganizationService();
    }

    public function listMine(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        return Response::json(true, 'Your verified organizations.', [
            'active_organization_uuid' => Session::get('auth_org_uuid'),
            'organizations'            => $this->orgs->repository()->listForUser($userId),
        ]);
    }

    public function create(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        $result = $this->orgs->createOrganization($userId, $request->body);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }
        return Response::json(true, $result['message'], ['organization' => $result['organization']], [], 201);
    }

    public function switchOrg(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        $result = $this->orgs->switchOrganization($userId, (string) ($request->body['organization_uuid'] ?? ''));
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, [], $result['status_code']);
        }
        return Response::json(true, $result['message'], [
            'organization' => $result['organization'],
            'csrf_token'   => Session::csrfToken(),
        ]);
    }

    /** Requires TenantMiddleware */
    public function showCurrent(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $org = $this->orgs->repository()->findByIdScoped($orgId);
        return Response::json(true, 'Active organization profile.', ['organization' => $org]);
    }

    /** Requires TenantMiddleware + org.settings.manage */
    public function updateCurrent(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->updateProfileAndSettings($orgId, $request->body, $userId);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }
        return Response::json(true, $result['message'], ['organization' => $this->orgs->repository()->findByIdScoped($orgId)]);
    }

    /** Requires TenantMiddleware + org.members.view */
    public function members(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        return Response::json(true, 'Organization members.', [
            'members'     => $this->orgs->repository()->listMembers($orgId),
            'invitations' => $this->orgs->repository()->listPendingInvitations($orgId),
        ]);
    }

    /** Requires TenantMiddleware + org.members.invite */
    public function invite(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->inviteUser(
            $orgId,
            (string) ($request->body['email'] ?? ''),
            (string) ($request->body['role_slug'] ?? ''),
            $userId
        );
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, [], 422);
        }
        $data = !empty($result['dev_invite_url']) ? ['dev_invite_url' => $result['dev_invite_url']] : null;
        return Response::json(true, $result['message'], $data, [], 201);
    }

    /** Requires TenantMiddleware + org.members.manage */
    public function assignRole(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->assignMemberRole(
            $orgId,
            (string) $request->param('memberUuid', ''),
            (string) ($request->body['role_slug'] ?? ''),
            $userId
        );
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }

    /** Requires TenantMiddleware + org.members.manage */
    public function removeMember(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->removeMember(
            $orgId,
            (string) $request->param('memberUuid', ''),
            $userId
        );
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }

    /** Requires PlatformAdminMiddleware */
    public function platformList(Request $request): Response
    {
        return Response::json(true, 'All platform organizations.', [
            'organizations' => $this->orgs->repository()->listAllForPlatform(),
        ]);
    }

    /** Requires PlatformAdminMiddleware */
    public function platformUpdateStatus(Request $request): Response
    {
        $adminUserId = (int) TenantContext::userId();
        $result = $this->orgs->setOrganizationStatus(
            (string) $request->param('orgUuid', ''),
            (string) ($request->body['status'] ?? ''),
            $adminUserId
        );
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }
}
