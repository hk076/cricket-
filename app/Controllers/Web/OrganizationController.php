<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\AuthService;
use App\Services\OrganizationService;

final class OrganizationController
{
    private OrganizationService $orgs;
    private AuthService $auth;

    public function __construct()
    {
        $this->orgs = new OrganizationService();
        $this->auth = new AuthService();
    }

    /** Organization Switcher & Membership List */
    public function index(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        return Response::view('organizations/index', [
            'title'         => 'My Organizations — HK Cricket SaaS',
            'organizations' => $this->orgs->repository()->listForUser($userId),
            'activeOrgUuid' => (string) Session::get('auth_org_uuid', ''),
            'flash'         => Session::pullFlash(),
        ]);
    }

    /** Organization Registration Page */
    public function showCreate(Request $request): Response
    {
        return Response::view('organizations/create', [
            'title'  => 'Create Organization — HK Cricket SaaS',
            'flash'  => Session::pullFlash(),
            'errors' => [],
            'old'    => ['timezone' => 'Asia/Kolkata'],
        ]);
    }

    public function create(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        $result = $this->orgs->createOrganization($userId, $request->body);

        if (!$result['ok']) {
            return Response::view('organizations/create', [
                'title'  => 'Create Organization — HK Cricket SaaS',
                'flash'  => ['type' => 'danger', 'message' => $result['message']],
                'errors' => $result['errors'] ?? [],
                'old'    => $request->body,
            ], 'layouts/main', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/organization/settings');
    }

    public function switchOrg(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id');
        $orgUuid = (string) ($request->body['organization_uuid'] ?? '');
        $result = $this->orgs->switchOrganization($userId, $orgUuid);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect($result['ok'] ? '/organization/settings' : '/organizations');
    }

    /** Organization Profile, Logo & Settings (requires TenantMiddleware) */
    public function showSettings(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $org = $this->orgs->repository()->findByIdScoped($orgId);

        return Response::view('organizations/settings', [
            'title'     => 'Organization Settings — HK Cricket SaaS',
            'org'       => $org,
            'settings'  => is_string($org['settings_json'] ?? null) ? (json_decode($org['settings_json'], true) ?: []) : [],
            'canEdit'   => TenantContext::hasPermission('org.settings.manage'),
            'canLogo'   => TenantContext::hasPermission('org.logo.manage'),
            'auditLogs' => TenantContext::hasPermission('audit.view') ? $this->orgs->repository()->listTenantAuditLogs($orgId, 15) : [],
            'flash'     => Session::pullFlash(),
            'errors'    => [],
        ]);
    }

    public function updateSettings(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->updateProfileAndSettings($orgId, $request->body, $userId);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/organization/settings');
    }

    public function uploadLogo(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $file = $_FILES['logo'] ?? [];

        $result = $this->orgs->uploadLogo($orgId, is_array($file) ? $file : [], $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/organization/settings');
    }

    /** Member Management, Invitations & Role Assignment (requires TenantMiddleware) */
    public function showMembers(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $devInviteUrl = Session::get('_dev_invite_url');
        Session::forget('_dev_invite_url');

        return Response::view('organizations/members', [
            'title'        => 'Members & Roles — HK Cricket SaaS',
            'org'          => $this->orgs->repository()->findByIdScoped($orgId),
            'members'      => $this->orgs->repository()->listMembers($orgId),
            'invitations'  => $this->orgs->repository()->listPendingInvitations($orgId),
            'roles'        => $this->orgs->repository()->listAssignableOrgRoles(),
            'canInvite'    => TenantContext::hasPermission('org.members.invite'),
            'canManage'    => TenantContext::hasPermission('org.members.manage'),
            'devInviteUrl' => is_string($devInviteUrl) ? $devInviteUrl : null,
            'flash'        => Session::pullFlash(),
        ]);
    }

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

        if (!empty($result['dev_invite_url'])) {
            Session::set('_dev_invite_url', (string) $result['dev_invite_url']);
        }
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/organization/members');
    }

    public function showAcceptInvitation(Request $request): Response
    {
        $token = (string) ($request->query['token'] ?? '');
        return Response::view('organizations/accept-invitation', [
            'title' => 'Accept Invitation — HK Cricket SaaS',
            'token' => $token,
            'flash' => Session::pullFlash(),
        ]);
    }

    public function acceptInvitation(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        $result = $this->orgs->acceptInvitation(
            (string) ($request->body['token'] ?? ''),
            (int) $user['id'],
            (string) $user['email']
        );
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect($result['ok'] ? '/organization/settings' : '/organizations');
    }

    public function assignRole(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->assignMemberRole(
            $orgId,
            (string) ($request->body['member_uuid'] ?? ''),
            (string) ($request->body['role_slug'] ?? ''),
            $userId
        );

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/organization/members');
    }

    public function removeMember(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->orgs->removeMember(
            $orgId,
            (string) ($request->body['member_uuid'] ?? ''),
            $userId
        );

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/organization/members');
    }

    /** Platform Super Admin Dashboard (guarded strictly by PlatformAdminMiddleware) */
    public function platformDashboard(Request $request): Response
    {
        return Response::view('platform/dashboard', [
            'title'         => 'Platform Admin — HK Cricket SaaS',
            'organizations' => $this->orgs->repository()->listAllForPlatform(),
            'auditLogs'     => $this->orgs->repository()->listPlatformAuditLogs(30),
            'statuses'      => OrganizationService::ALLOWED_ORG_STATUSES,
            'flash'         => Session::pullFlash(),
        ]);
    }

    public function platformUpdateStatus(Request $request): Response
    {
        $adminUserId = (int) TenantContext::userId();
        $result = $this->orgs->setOrganizationStatus(
            (string) ($request->body['organization_uuid'] ?? ''),
            (string) ($request->body['status'] ?? ''),
            $adminUserId
        );

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/platform/admin');
    }
}
