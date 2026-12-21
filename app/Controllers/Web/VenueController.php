<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\VenueService;

/**
 * Multi-Tenant Venue Management Web Controller.
 */
final class VenueController
{
    private VenueService $venues;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->venues = new VenueService();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 12;

        if ($status !== 'all' && !array_key_exists($status, VenueService::ALLOWED_STATUSES)) {
            $status = 'all';
        }

        $result = $this->venues->repository()->list($orgId, $search, $status, $page, $perPage);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        return Response::view('venues/index', [
            'title'       => 'Venues — HK Cricket SaaS',
            'activeNav'   => 'venues',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $page,
            'totalPages'  => $totalPages,
            'search'      => $search,
            'status'      => $status,
            'statuses'    => VenueService::ALLOWED_STATUSES,
            'canManage'   => TenantContext::hasPermission('tournaments.manage') || TenantContext::hasPermission('matches.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showCreate(Request $request): Response
    {
        return Response::view('venues/form', [
            'title'       => 'Add Venue — HK Cricket SaaS',
            'activeNav'   => 'venues',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'create',
            'formAction'  => '/venues',
            'venue'       => ['country' => 'India', 'status' => 'active'],
            'statuses'    => VenueService::ALLOWED_STATUSES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $result = $this->venues->create($orgId, $request->body, (int) TenantContext::userId());
        if (!$result['ok']) {
            return Response::view('venues/form', [
                'title'       => 'Add Venue — HK Cricket SaaS',
                'activeNav'   => 'venues',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'create',
                'formAction'  => '/venues',
                'venue'       => $request->body,
                'statuses'    => VenueService::ALLOWED_STATUSES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/venues');
    }

    public function showEdit(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $venue = $this->venues->repository()->findByUuid($orgId, $uuid);
        if (!$venue) {
            Session::flash('danger', 'Venue not found in your organization.');
            return Response::redirect('/venues');
        }

        return Response::view('venues/form', [
            'title'       => 'Edit ' . $venue['name'] . ' — HK Cricket SaaS',
            'activeNav'   => 'venues',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'edit',
            'formAction'  => '/venues/' . $uuid,
            'venue'       => $venue,
            'statuses'    => VenueService::ALLOWED_STATUSES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->venues->update($orgId, $uuid, $request->body, (int) TenantContext::userId());
        if (!$result['ok']) {
            if ($result['status_code'] === 404) {
                Session::flash('danger', $result['message']);
                return Response::redirect('/venues');
            }
            return Response::view('venues/form', [
                'title'       => 'Edit Venue — HK Cricket SaaS',
                'activeNav'   => 'venues',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'edit',
                'formAction'  => '/venues/' . $uuid,
                'venue'       => array_merge($request->body, ['uuid' => $uuid]),
                'statuses'    => VenueService::ALLOWED_STATUSES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/venues');
    }

    public function deleteOrArchive(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->venues->deleteOrArchive($orgId, $uuid, (int) TenantContext::userId());
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/venues');
    }
}
