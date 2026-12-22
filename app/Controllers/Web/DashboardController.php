<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;

/**
 * Organizer Dashboard Web Controller.
 * Strictly consumes the server-verified organization_id from TenantContext.
 * NEVER reads organization_id from URL, GET, POST, or JavaScript.
 */
final class DashboardController
{
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = (string) ($request->query['search'] ?? '');
        $filter = (string) ($request->query['filter'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 10)));

        $overview = $this->dashboard->getOverview($orgId, $search, $filter, $page, $perPage);
        $orgName = (string) ($overview['organization']['name'] ?? TenantContext::organizationName() ?? 'Organization');

        return Response::view('dashboard/index', [
            'title'       => 'Dashboard — ' . $orgName . ' | HK Cricket SaaS',
            'activeNav'   => 'dashboard',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'overview'    => $overview,
            'guide'       => $this->guideFor($orgId),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    /** Guided setup is shown to members who can manage tournaments or matches. */
    private function guideFor(int $orgId): ?array
    {
        if (!TenantContext::hasPermission('tournaments.manage') && !TenantContext::hasPermission('matches.manage')) {
            return null;
        }
        try {
            return (new \App\Services\SetupGuideService())->build($orgId);
        } catch (\Throwable $e) {
            \App\Core\Logger::warning('setup_guide_failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    public function setup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $guide = $this->guideFor($orgId);
        if ($guide === null) {
            Session::flash('info', 'The setup guide is for organizers who manage tournaments.');
            return Response::redirect('/dashboard');
        }
        return Response::view('dashboard/setup', [
            'title'       => 'Setup Guide — HK Cricket SaaS',
            'activeNav'   => 'setup',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'guide'       => $guide,
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function module(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $moduleKey = strtolower(trim((string) $request->param('module', '')));
        $sidebarMenu = $this->dashboard->buildSidebarMenu();
        $moduleData = $this->dashboard->getModuleShellData($orgId, $moduleKey);

        if ($moduleData === null) {
            return Response::view('dashboard/module', [
                'title'       => 'Module Not Found — HK Cricket SaaS',
                'activeNav'   => 'dashboard',
                'sidebarMenu' => $sidebarMenu,
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        if (!empty($moduleData['forbidden'])) {
            return Response::view('dashboard/module', [
                'title'       => 'Access Restricted — HK Cricket SaaS',
                'activeNav'   => 'dashboard',
                'sidebarMenu' => $sidebarMenu,
                'notFound'    => false,
                'forbidden'   => true,
                'module'      => $moduleData,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 403);
        }

        return Response::view('dashboard/module', [
            'title'       => $moduleData['title'] . ' — HK Cricket SaaS',
            'activeNav'   => $moduleKey,
            'sidebarMenu' => $sidebarMenu,
            'notFound'    => false,
            'forbidden'   => false,
            'module'      => $moduleData,
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }
}
