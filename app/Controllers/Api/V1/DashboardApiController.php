<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Services\DashboardService;

/**
 * Organizer Dashboard REST API (/api/v1/dashboard).
 * Strictly resolves organization_id from TenantContext (verified membership).
 * NEVER accepts organization_id from query, body, or headers.
 */
final class DashboardApiController
{
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->dashboard = new DashboardService();
    }

    public function overview(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = (string) ($request->query['search'] ?? '');
        $filter = (string) ($request->query['filter'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 10)));

        $overview = $this->dashboard->getOverview($orgId, $search, $filter, $page, $perPage);
        $overview['sidebar'] = $this->dashboard->buildSidebarMenu();

        return Response::json(
            true,
            'Organizer dashboard overview.',
            $overview,
            [],
            200,
            [
                'page'        => $overview['match_directory']['page'],
                'per_page'    => $overview['match_directory']['per_page'],
                'total'       => $overview['match_directory']['total'],
                'total_pages' => $overview['match_directory']['total_pages'],
            ]
        );
    }
}
