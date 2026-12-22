<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\PlayerService;

/**
 * Multi-Tenant Player Registry Web Controller.
 */
final class PlayerController
{
    private PlayerService $players;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->players = new PlayerService();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $role = (string) ($request->query['role'] ?? 'all');
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 15;

        if ($role !== 'all' && !array_key_exists($role, PlayerService::ALLOWED_ROLES)) {
            $role = 'all';
        }
        if ($status !== 'all' && !array_key_exists($status, PlayerService::ALLOWED_STATUSES)) {
            $status = 'all';
        }

        $result = $this->players->repository()->list($orgId, $search, $role, $status, $page, $perPage);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));
        $csvErrors = Session::get('_csv_import_errors');
        Session::forget('_csv_import_errors');

        return Response::view('players/index', [
            'title'         => 'Players — HK Cricket SaaS',
            'activeNav'     => 'players',
            'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
            'items'         => $result['items'],
            'total'         => $result['total'],
            'page'          => $page,
            'totalPages'    => $totalPages,
            'search'        => $search,
            'role'          => $role,
            'status'        => $status,
            'roles'         => PlayerService::ALLOWED_ROLES,
            'statuses'      => PlayerService::ALLOWED_STATUSES,
            'canManage'     => TenantContext::hasPermission('teams.manage'),
            'csvErrors'     => is_array($csvErrors) ? $csvErrors : [],
            'flash'         => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showCreate(Request $request): Response
    {
        return Response::view('players/form', [
            'title'         => 'Create Player — HK Cricket SaaS',
            'activeNav'     => 'players',
            'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
            'mode'          => 'create',
            'formAction'    => '/players',
            'player'        => ['batting_style' => 'right_hand', 'player_role' => 'all_rounder', 'status' => 'active'],
            'battingStyles' => PlayerService::ALLOWED_BATTING_STYLES,
            'roles'         => PlayerService::ALLOWED_ROLES,
            'statuses'      => PlayerService::ALLOWED_STATUSES,
            'errors'        => [],
            'flash'         => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->players->create($orgId, $request->body, $userId);

        if (!$result['ok']) {
            return Response::view('players/form', [
                'title'         => 'Create Player — HK Cricket SaaS',
                'activeNav'     => 'players',
                'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
                'mode'          => 'create',
                'formAction'    => '/players',
                'player'        => $request->body,
                'battingStyles' => PlayerService::ALLOWED_BATTING_STYLES,
                'roles'         => PlayerService::ALLOWED_ROLES,
                'statuses'      => PlayerService::ALLOWED_STATUSES,
                'errors'        => $result['errors'],
                'flash'         => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        $uuid = (string) ($result['player']['uuid'] ?? '');
        $msg = (string) $result['message'];
        $flashType = 'success';
        if ($uuid !== '' && isset($_FILES['photo']) && is_array($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoRes = $this->players->uploadPhoto($orgId, $uuid, $_FILES['photo'], $userId);
            if ($photoRes['ok']) {
                $msg .= ' Photo uploaded!';
            } else {
                $msg .= ' (Photo skipped: ' . $photoRes['message'] . ')';
                $flashType = 'warning';
            }
        }
        Session::flash($flashType, $msg);
        return Response::redirect($uuid !== '' ? '/players/' . $uuid : '/players');
    }

    public function show(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $player = $this->players->repository()->findByUuid($orgId, $uuid);

        if (!$player) {
            return Response::view('dashboard/module', [
                'title'       => 'Player Not Found — HK Cricket SaaS',
                'activeNav'   => 'players',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        $playerId = (int) $player['id'];
        return Response::view('players/show', [
            'title'         => $player['full_name'] . ' — HK Cricket SaaS',
            'activeNav'     => 'players',
            'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
            'player'        => $player,
            'stats'         => $this->players->repository()->getCareerStats($orgId, $playerId),
            'history'       => $this->players->repository()->getMembershipHistory($orgId, $playerId),
            'battingStyles' => PlayerService::ALLOWED_BATTING_STYLES,
            'roles'         => PlayerService::ALLOWED_ROLES,
            'canManage'     => TenantContext::hasPermission('teams.manage'),
            'flash'         => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showEdit(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $player = $this->players->repository()->findByUuid($orgId, $uuid);
        if (!$player) {
            Session::flash('danger', 'Player not found in your organization.');
            return Response::redirect('/players');
        }

        return Response::view('players/form', [
            'title'         => 'Edit ' . $player['full_name'] . ' — HK Cricket SaaS',
            'activeNav'     => 'players',
            'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
            'mode'          => 'edit',
            'formAction'    => '/players/' . $uuid,
            'player'        => $player,
            'battingStyles' => PlayerService::ALLOWED_BATTING_STYLES,
            'roles'         => PlayerService::ALLOWED_ROLES,
            'statuses'      => PlayerService::ALLOWED_STATUSES,
            'errors'        => [],
            'flash'         => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->players->update($orgId, $uuid, $request->body, $userId);

        if (!$result['ok']) {
            if ($result['status_code'] === 404) {
                Session::flash('danger', $result['message']);
                return Response::redirect('/players');
            }
            return Response::view('players/form', [
                'title'         => 'Edit Player — HK Cricket SaaS',
                'activeNav'     => 'players',
                'sidebarMenu'   => $this->dashboard->buildSidebarMenu(),
                'mode'          => 'edit',
                'formAction'    => '/players/' . $uuid,
                'player'        => array_merge($request->body, ['uuid' => $uuid]),
                'battingStyles' => PlayerService::ALLOWED_BATTING_STYLES,
                'roles'         => PlayerService::ALLOWED_ROLES,
                'statuses'      => PlayerService::ALLOWED_STATUSES,
                'errors'        => $result['errors'],
                'flash'         => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        $msg = (string) $result['message'];
        $flashType = 'success';
        if (isset($_FILES['photo']) && is_array($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoRes = $this->players->uploadPhoto($orgId, $uuid, $_FILES['photo'], $userId);
            if ($photoRes['ok']) {
                $msg .= ' Photo updated!';
            } else {
                $msg .= ' (Photo skipped: ' . $photoRes['message'] . ')';
                $flashType = 'warning';
            }
        }
        Session::flash($flashType, $msg);
        return Response::redirect('/players/' . $uuid);
    }

    public function uploadPhoto(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $file = $_FILES['photo'] ?? [];
        $result = $this->players->uploadPhoto($orgId, $uuid, is_array($file) ? $file : [], $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/players/' . $uuid);
    }

    public function removePhoto(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->players->removePhoto($orgId, $uuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/players/' . $uuid);
    }

    public function importCsv(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $file = $_FILES['csv_file'] ?? [];
        $result = $this->players->importFromUploadedCsv($orgId, is_array($file) ? $file : [], $userId);
        if (!empty($result['summary']['errors'])) {
            Session::set('_csv_import_errors', $result['summary']['errors']);
        }
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/players');
    }
}
