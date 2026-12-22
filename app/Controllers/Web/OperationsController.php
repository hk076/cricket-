<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\OperationsRepository;
use App\Services\DashboardService;

/**
 * Completed Organizer Modules: Scorers Hub (`/scorers`) & Reports/Exports (`/reports`).
 */
final class OperationsController
{
    public function __construct(
        private readonly OperationsRepository $repo = new OperationsRepository(),
        private readonly DashboardService $dashboard = new DashboardService()
    ) {
    }

    public function scorers(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();

        return Response::view('scorers/index', [
            'title'       => 'Scorers & Officials — HK Cricket SaaS',
            'activeNav'   => 'scorers',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'scorers'     => $this->repo->listOrganizationScorers($orgId),
            'assignments' => $this->repo->listMatchScorerAssignments($orgId),
            'canManage'   => TenantContext::hasPermission('matches.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function reports(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = trim((string) ($request->query['q'] ?? ''));
        $canViewAudit = TenantContext::hasPermission('audit.view');

        return Response::view('reports/index', [
            'title'        => 'Reports & Exports — HK Cricket SaaS',
            'activeNav'    => 'reports',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'summary'      => $this->repo->getReportSummary($orgId),
            'canViewAudit' => $canViewAudit,
            'auditLogs'    => $canViewAudit ? $this->repo->listAuditLogs($orgId, $search, 80) : [],
            'search'       => $search,
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function exportCsv(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $type = strtolower(trim((string) $request->param('type', '')));

        switch ($type) {
            case 'matches':
                $filename = 'matches-report.csv';
                $headers = ['Tournament', 'Match #', 'Status', 'Team A', 'Team B', 'Venue', 'Overs', 'Scheduled UTC', 'Result'];
                $rows = array_map(static fn (array $r): array => [
                    $r['tournament_name'] ?? '',
                    $r['match_number'] ?? '',
                    $r['status'] ?? '',
                    $r['team_a_name'] ?? '',
                    $r['team_b_name'] ?? '',
                    $r['venue_name'] ?? '',
                    $r['overs_per_innings'] ?? '',
                    $r['scheduled_at_utc'] ?? '',
                    $r['result_summary'] ?? '',
                ], $this->repo->exportMatchesRows($orgId));
                break;

            case 'players':
                $filename = 'players-report.csv';
                $headers = ['Full Name', 'Display Name', 'Jersey #', 'Role', 'Batting Style', 'Bowling Style', 'City', 'Status'];
                $rows = array_map(static fn (array $r): array => [
                    $r['full_name'] ?? '',
                    $r['display_name'] ?? '',
                    $r['jersey_number'] ?? '',
                    $r['playing_role'] ?? '',
                    $r['batting_style'] ?? '',
                    $r['bowling_style'] ?? '',
                    $r['city'] ?? '',
                    $r['status'] ?? '',
                ], $this->repo->exportPlayersRows($orgId));
                break;

            case 'points-table':
                $filename = 'points-table-report.csv';
                $headers = ['Tournament', 'Team', 'Played', 'Won', 'Lost', 'Tied', 'No Result', 'Points', 'Runs Scored', 'Balls Faced', 'Runs Conceded', 'Balls Bowled', 'NRR'];
                $rows = array_map(static fn (array $r): array => [
                    $r['tournament_name'] ?? '',
                    $r['team_name'] ?? '',
                    $r['played'] ?? 0,
                    $r['won'] ?? 0,
                    $r['lost'] ?? 0,
                    $r['tied'] ?? 0,
                    $r['no_result'] ?? 0,
                    $r['points'] ?? 0,
                    $r['runs_scored'] ?? 0,
                    $r['legal_balls_faced'] ?? 0,
                    $r['runs_conceded'] ?? 0,
                    $r['legal_balls_bowled'] ?? 0,
                    $r['nrr'] ?? '0.000',
                ], $this->repo->exportPointsRows($orgId));
                break;

            case 'audit-logs':
                if (!TenantContext::hasPermission('audit.view')) {
                    return new Response('403 Forbidden', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
                }
                $filename = 'audit-logs-report.csv';
                $headers = ['Timestamp UTC', 'Action', 'Entity Type', 'Entity ID', 'Actor Name', 'Actor Email', 'IP Address'];
                $rows = array_map(static fn (array $r): array => [
                    $r['created_at'] ?? '',
                    $r['action'] ?? '',
                    $r['entity_type'] ?? '',
                    $r['entity_id'] ?? '',
                    $r['actor_name'] ?? 'System',
                    $r['actor_email'] ?? '',
                    $r['ip_address'] ?? '',
                ], $this->repo->listAuditLogs($orgId, '', 200));
                break;

            default:
                return new Response('Unknown export type.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return new Response('Unable to build CSV export.', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            fputcsv($fp, array_map([self::class, 'neutralizeCsvCell'], $row));
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return new Response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /** Neutralize spreadsheet formula injection characters in CSV exports. */
    public static function neutralizeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }
}
