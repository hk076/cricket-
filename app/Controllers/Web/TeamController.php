<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\PlayerService;
use App\Services\TeamService;

/**
 * Multi-Tenant Team & Squad Management Web Controller.
 */
final class TeamController
{
    private TeamService $teams;
    private PlayerService $players;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->teams = new TeamService();
        $this->players = new PlayerService();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 12;

        if ($status !== 'all' && !array_key_exists($status, TeamService::ALLOWED_STATUSES)) {
            $status = 'all';
        }

        $result = $this->teams->repository()->list($orgId, $search, $status, $page, $perPage);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        return Response::view('teams/index', [
            'title'       => 'Teams — HK Cricket SaaS',
            'activeNav'   => 'teams',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $page,
            'totalPages'  => $totalPages,
            'search'      => $search,
            'status'      => $status,
            'statuses'    => TeamService::ALLOWED_STATUSES,
            'canManage'   => TenantContext::hasPermission('teams.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showCreate(Request $request): Response
    {
        return Response::view('teams/form', [
            'title'       => 'Create Team — HK Cricket SaaS',
            'activeNav'   => 'teams',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'create',
            'formAction'  => '/teams',
            'team'        => ['primary_color' => '#0B1F4D', 'status' => 'active'],
            'statuses'    => TeamService::ALLOWED_STATUSES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->teams->create($orgId, $request->body, $userId);

        if (!$result['ok']) {
            return Response::view('teams/form', [
                'title'       => 'Create Team — HK Cricket SaaS',
                'activeNav'   => 'teams',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'create',
                'formAction'  => '/teams',
                'team'        => $request->body,
                'statuses'    => TeamService::ALLOWED_STATUSES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        $uuid = (string) ($result['team']['uuid'] ?? '');
        return Response::redirect($uuid !== '' ? '/teams/' . $uuid : '/teams');
    }

    public function show(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $team = $this->teams->repository()->findByUuid($orgId, $uuid);

        if (!$team) {
            return Response::view('dashboard/module', [
                'title'       => 'Team Not Found — HK Cricket SaaS',
                'activeNav'   => 'teams',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        $teamId = (int) $team['id'];
        $squad = $this->teams->repository()->listSquad($orgId, $teamId, null, true);
        $activeSquad = array_values(array_filter($squad, static fn (array $r): bool => ($r['membership_status'] ?? '') === 'active'));
        $historySquad = array_values(array_filter($squad, static fn (array $r): bool => ($r['membership_status'] ?? '') !== 'active'));
        $csvImportErrors = Session::get('_csv_import_errors');
        Session::forget('_csv_import_errors');

        // Offer only tournaments this team has not joined yet.
        $registeredTournaments = $this->teams->repository()->listRegisteredTournaments($orgId, $teamId);
        $joinedTournamentUuids = array_flip(array_map(static fn (array $r): string => (string) $r['tournament_uuid'], $registeredTournaments));
        $availableTournaments = array_values(array_filter(
            $this->teams->repository()->listAvailableTournaments($orgId),
            static fn (array $t): bool => !isset($joinedTournamentUuids[(string) $t['uuid']])
        ));

        return Response::view('teams/show', [
            'title'                => $team['name'] . ' — HK Cricket SaaS',
            'activeNav'            => 'teams',
            'sidebarMenu'          => $this->dashboard->buildSidebarMenu(),
            'team'                 => $team,
            'activeSquad'          => $activeSquad,
            'historySquad'         => $historySquad,
            'allPlayers'           => $this->players->repository()->listAllActive($orgId),
            'registeredTournaments'=> $registeredTournaments,
            'availableTournaments' => $availableTournaments,
            'canManage'            => TenantContext::hasPermission('teams.manage'),
            'csvImportErrors'      => is_array($csvImportErrors) ? $csvImportErrors : [],
            'flash'                => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showEdit(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $team = $this->teams->repository()->findByUuid($orgId, $uuid);
        if (!$team) {
            Session::flash('danger', 'Team not found in your organization.');
            return Response::redirect('/teams');
        }

        return Response::view('teams/form', [
            'title'       => 'Edit ' . $team['name'] . ' — HK Cricket SaaS',
            'activeNav'   => 'teams',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'edit',
            'formAction'  => '/teams/' . $uuid,
            'team'        => $team,
            'statuses'    => TeamService::ALLOWED_STATUSES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->teams->update($orgId, $uuid, $request->body, $userId);

        if (!$result['ok']) {
            if ($result['status_code'] === 404) {
                Session::flash('danger', $result['message']);
                return Response::redirect('/teams');
            }
            return Response::view('teams/form', [
                'title'       => 'Edit Team — HK Cricket SaaS',
                'activeNav'   => 'teams',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'edit',
                'formAction'  => '/teams/' . $uuid,
                'team'        => array_merge($request->body, ['uuid' => $uuid]),
                'statuses'    => TeamService::ALLOWED_STATUSES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/teams/' . $uuid);
    }

    public function deleteOrArchive(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->teams->deleteOrArchive($orgId, $uuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams');
    }

    public function uploadLogo(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $file = $_FILES['logo'] ?? [];
        $result = $this->teams->uploadLogo($orgId, $uuid, is_array($file) ? $file : [], $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid);
    }

    public function registerTournament(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        $result = $this->teams->registerInTournament($orgId, $uuid, $tournUuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid . '#tournaments');
    }

    public function addPlayer(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $playerUuid = trim((string) ($request->body['player_uuid'] ?? ''));
        $jerseyRaw = trim((string) ($request->body['jersey_number'] ?? ''));
        $jersey = ($jerseyRaw !== '' && ctype_digit($jerseyRaw)) ? (int) $jerseyRaw : null;
        $isWk = !empty($request->body['is_wicket_keeper']);

        $result = $this->teams->addPlayerToSquad($orgId, $uuid, $playerUuid, $userId, null, $jersey, $isWk);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid . '#squad');
    }

    public function removePlayer(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $playerUuid = trim((string) ($request->body['player_uuid'] ?? ''));

        $result = $this->teams->removePlayerFromSquad($orgId, $uuid, $playerUuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid . '#squad');
    }

    public function setLeadership(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $playerUuid = trim((string) ($request->body['player_uuid'] ?? ''));
        $role = trim((string) ($request->body['role'] ?? ''));

        $result = $this->teams->setSquadLeadership($orgId, $uuid, $playerUuid, $role, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid . '#squad');
    }

    public function importPlayersCsv(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $file = $_FILES['csv_file'] ?? [];
        $result = $this->players->importFromUploadedCsv($orgId, is_array($file) ? $file : [], $userId, $uuid, $this->teams);

        if (!empty($result['summary']['errors'])) {
            Session::set('_csv_import_errors', $result['summary']['errors']);
        }
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/teams/' . $uuid . '#squad');
    }
}
