<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\StatisticsService;

/**
 * Phase 9 Web Controller — Scorecards, Points Table, NRR, Leaderboards & Awards.
 */
final class StatisticsController
{
    private StatisticsService $stats;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->stats = new StatisticsService();
        $this->dashboard = new DashboardService();
    }

    public function matchScorecard(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $card = $this->stats->getMatchScorecard($orgId, $uuid);

        if (!$card) {
            return Response::view('dashboard/module', [
                'title'       => 'Scorecard Not Found — HK Cricket SaaS',
                'activeNav'   => 'matches',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'module'      => [
                    'title'       => 'Scorecard Not Found',
                    'phase'       => 'Phase 9',
                    'description' => 'The requested match scorecard does not exist in your active organization.',
                ],
                'moduleStats' => [],
            ], 'layouts/dashboard', 404);
        }

        return Response::view('statistics/scorecard', [
            'title'       => 'Scorecard — ' . $card['match']['team_a_name'] . ' vs ' . $card['match']['team_b_name'],
            'activeNav'   => 'matches',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'card'        => $card,
            'canScore'    => TenantContext::hasPermission('scoring.assist'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function pointsTable(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $tournUuid = isset($request->query['tournament']) ? trim((string) $request->query['tournament']) : null;
        $data = $this->stats->getPointsTable($orgId, $tournUuid);

        return Response::view('statistics/points_table', [
            'title'       => 'Points Table & NRR — HK Cricket SaaS',
            'activeNav'   => 'points-table',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'data'        => $data,
            'canManage'   => TenantContext::hasPermission('tournaments.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function recalculate(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        $res = $this->stats->recalculateTournament($orgId, $tournUuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        $redirect = $tournUuid !== '' ? '/points-table?tournament=' . rawurlencode($tournUuid) : '/points-table';
        return Response::redirect($redirect);
    }

    public function statistics(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $tournUuid = isset($request->query['tournament']) ? trim((string) $request->query['tournament']) : null;
        $minBalls = max(1, (int) ($request->query['min_balls'] ?? 1));
        $minOversBowled = max(1, (int) ($request->query['min_balls_bowled'] ?? 6));
        $data = $this->stats->getTournamentStatistics($orgId, $tournUuid, 1, $minBalls, $minOversBowled);

        return Response::view('statistics/index', [
            'title'       => 'Statistics & Leaderboards — HK Cricket SaaS',
            'activeNav'   => 'statistics',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'data'        => $data,
            'canManage'   => TenantContext::hasPermission('tournaments.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function awards(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $tournUuid = isset($request->query['tournament']) ? trim((string) $request->query['tournament']) : null;
        $data = $this->stats->getAwardsPageData($orgId, $tournUuid);

        return Response::view('awards/index', [
            'title'       => 'Tournament Awards — HK Cricket SaaS',
            'activeNav'   => 'awards',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'data'        => $data,
            'canManage'   => TenantContext::hasPermission('tournaments.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function storeAward(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        $res = $this->stats->createAward($orgId, $request->body, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        $redirect = $tournUuid !== '' ? '/awards?tournament=' . rawurlencode($tournUuid) : '/awards';
        return Response::redirect($redirect);
    }

    public function deleteAward(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $awardUuid = trim((string) $request->param('awardUuid', ''));
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        $res = $this->stats->deleteAward($orgId, $awardUuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        $redirect = $tournUuid !== '' ? '/awards?tournament=' . rawurlencode($tournUuid) : '/awards';
        return Response::redirect($redirect);
    }
}
