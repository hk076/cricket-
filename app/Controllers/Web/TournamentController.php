<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\TournamentService;

/**
 * Multi-Tenant Tournament Management Web Controller.
 * Strictly resolves organization_id from verified TenantContext.
 */
final class TournamentController
{
    private TournamentService $tournaments;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->tournaments = new TournamentService();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $format = (string) ($request->query['format'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 10;

        if ($status !== 'all' && !array_key_exists($status, TournamentService::ALLOWED_STATUSES)) {
            $status = 'all';
        }
        if ($format !== 'all' && !array_key_exists($format, TournamentService::ALLOWED_FORMATS)) {
            $format = 'all';
        }

        $result = $this->tournaments->repository()->list($orgId, $search, $status, $format, $page, $perPage);
        $items = array_map([TournamentService::class, 'decorateTournament'], $result['items']);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        return Response::view('tournaments/index', [
            'title'       => 'Tournaments — HK Cricket SaaS',
            'activeNav'   => 'tournaments',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'items'       => $items,
            'total'       => $result['total'],
            'page'        => $page,
            'totalPages'  => $totalPages,
            'search'      => $search,
            'status'      => $status,
            'format'      => $format,
            'canManage'   => TenantContext::hasPermission('tournaments.manage'),
            'statuses'    => TournamentService::ALLOWED_STATUSES,
            'formats'     => TournamentService::ALLOWED_FORMATS,
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showCreate(Request $request): Response
    {
        return Response::view('tournaments/form', [
            'title'       => 'Create Tournament — HK Cricket SaaS',
            'activeNav'   => 'tournaments',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'create',
            'formAction'  => '/tournaments',
            'tournament'  => $this->defaultFormValues(),
            'formats'     => TournamentService::ALLOWED_FORMATS,
            'ballTypes'   => TournamentService::ALLOWED_BALL_TYPES,
            'visibilities'=> TournamentService::ALLOWED_VISIBILITIES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->tournaments->create($orgId, $request->body, $userId);

        if (!$result['ok']) {
            return Response::view('tournaments/form', [
                'title'       => 'Create Tournament — HK Cricket SaaS',
                'activeNav'   => 'tournaments',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'create',
                'formAction'  => '/tournaments',
                'tournament'  => array_merge($this->defaultFormValues(), $request->body),
                'formats'     => TournamentService::ALLOWED_FORMATS,
                'ballTypes'   => TournamentService::ALLOWED_BALL_TYPES,
                'visibilities'=> TournamentService::ALLOWED_VISIBILITIES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        $uuid = (string) ($result['tournament']['uuid'] ?? '');
        return Response::redirect($uuid !== '' ? '/tournaments/' . $uuid : '/tournaments');
    }

    public function show(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $raw = $this->tournaments->repository()->findByUuid($orgId, $uuid);

        if (!$raw) {
            return Response::view('dashboard/module', [
                'title'       => 'Tournament Not Found — HK Cricket SaaS',
                'activeNav'   => 'tournaments',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        $tournId = (int) $raw['id'];
        $decorated = TournamentService::decorateTournament($raw);
        $stages = $this->tournaments->repository()->listStages($orgId, $tournId);
        $groups = $this->tournaments->repository()->listGroups($orgId, $tournId);
        $tournTeams = $this->tournaments->repository()->listTournamentTeams($orgId, $tournId);
        $orgTeams = $this->tournaments->repository()->listOrgTeams($orgId);

        // Organize teams by group_uuid for clean display
        $teamsByGroup = [];
        foreach ($tournTeams as $entry) {
            $gUuid = (string) ($entry['group_uuid'] ?? '');
            if ($gUuid !== '') {
                $teamsByGroup[$gUuid][] = $entry;
            }
        }

        return Response::view('tournaments/show', [
            'title'        => $decorated['name'] . ' — HK Cricket SaaS',
            'activeNav'    => 'tournaments',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'tournament'   => $decorated,
            'stages'       => $stages,
            'groups'       => $groups,
            'tournTeams'   => $tournTeams,
            'teamsByGroup' => $teamsByGroup,
            'orgTeams'     => $orgTeams,
            'stagePresets' => TournamentService::STAGE_PRESETS,
            'canManage'    => TenantContext::hasPermission('tournaments.manage'),
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showEdit(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $raw = $this->tournaments->repository()->findByUuid($orgId, $uuid);

        if (!$raw) {
            Session::flash('danger', 'Tournament not found in your organization.');
            return Response::redirect('/tournaments');
        }
        $decorated = TournamentService::decorateTournament($raw);
        if ($decorated['status'] === 'archived') {
            Session::flash('warning', 'Archived tournaments cannot be edited.');
            return Response::redirect('/tournaments/' . $uuid);
        }

        return Response::view('tournaments/form', [
            'title'       => 'Edit ' . $decorated['name'] . ' — HK Cricket SaaS',
            'activeNav'   => 'tournaments',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'mode'        => 'edit',
            'formAction'  => '/tournaments/' . $uuid,
            'tournament'  => $this->toFormValues($decorated),
            'formats'     => TournamentService::ALLOWED_FORMATS,
            'ballTypes'   => TournamentService::ALLOWED_BALL_TYPES,
            'visibilities'=> TournamentService::ALLOWED_VISIBILITIES,
            'errors'      => [],
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->update($orgId, $uuid, $request->body, $userId);

        if (!$result['ok']) {
            if ($result['status_code'] === 404) {
                Session::flash('danger', $result['message']);
                return Response::redirect('/tournaments');
            }
            return Response::view('tournaments/form', [
                'title'       => 'Edit Tournament — HK Cricket SaaS',
                'activeNav'   => 'tournaments',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'mode'        => 'edit',
                'formAction'  => '/tournaments/' . $uuid,
                'tournament'  => array_merge($this->defaultFormValues(), $request->body, ['uuid' => $uuid]),
                'formats'     => TournamentService::ALLOWED_FORMATS,
                'ballTypes'   => TournamentService::ALLOWED_BALL_TYPES,
                'visibilities'=> TournamentService::ALLOWED_VISIBILITIES,
                'errors'      => $result['errors'],
                'flash'       => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', $result['status_code']);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/tournaments/' . $uuid);
    }

    public function uploadMedia(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $kind = trim((string) ($request->body['kind'] ?? ''));
        $file = $_FILES['image'] ?? [];

        $result = $this->tournaments->uploadMedia($orgId, $uuid, $kind, is_array($file) ? $file : [], $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid);
    }

    public function publish(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $targetStatus = trim((string) ($request->body['target_status'] ?? 'registration'));

        $result = $this->tournaments->publish($orgId, $uuid, $userId, $targetStatus);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid);
    }

    public function archive(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));

        $result = $this->tournaments->archive($orgId, $uuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid);
    }

    public function addStage(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->addStage($orgId, $uuid, $request->body, $userId);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#stages');
    }

    public function deleteStage(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $stageUuid = trim((string) $request->param('stageUuid', ''));
        $result = $this->tournaments->deleteStage($orgId, $uuid, $stageUuid, $userId);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#stages');
    }

    public function createGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->createGroup($orgId, $uuid, $request->body, $userId);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#groups');
    }

    public function updateGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $groupUuid = trim((string) $request->param('groupUuid', ''));
        $result = $this->tournaments->updateGroup($orgId, $uuid, $groupUuid, $request->body, $userId);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#groups');
    }

    public function assignTeamToGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $groupUuid = trim((string) $request->param('groupUuid', ''));
        $teamUuid = trim((string) ($request->body['team_uuid'] ?? ''));

        $result = $this->tournaments->assignTeamToGroup($orgId, $uuid, $groupUuid, $teamUuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#groups');
    }

    public function removeTeamFromGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $groupUuid = trim((string) $request->param('groupUuid', ''));
        $teamUuid = trim((string) ($request->body['team_uuid'] ?? ''));

        $result = $this->tournaments->removeTeamFromGroup($orgId, $uuid, $groupUuid, $teamUuid, $userId);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/tournaments/' . $uuid . '#groups');
    }

    /** @return array<string, mixed> */
    private function defaultFormValues(): array
    {
        return [
            'name'                   => '',
            'short_name'             => '',
            'season_label'           => date('Y'),
            'format'                 => 'group_knockout',
            'ball_type'              => 'leather',
            'overs_per_innings'      => 20,
            'balls_per_over'         => 6,
            'max_teams'              => 16,
            'wide_runs'              => 1,
            'no_ball_runs'           => 1,
            'free_hit_on_no_ball'    => 1,
            'super_over_enabled'     => 1,
            'points_win'             => 2,
            'points_tie'             => 1,
            'points_no_result'       => 1,
            'points_loss'            => 0,
            'nrr_all_out_full_quota' => 1,
            'visibility'             => 'public',
            'start_date'             => '',
            'end_date'               => '',
            'registration_deadline'  => '',
            'entry_fee'              => '0',
            'entry_fee_currency'     => 'INR',
            'prize_total_pool'       => '0',
            'prize_winner'           => '',
            'prize_runner_up'        => '',
            'prize_mvp'              => '',
            'prize_best_batter'      => '',
            'prize_best_bowler'      => '',
            'prize_notes'            => '',
            'description'            => '',
            'custom_rules'           => '',
        ];
    }

    /**
     * @param array<string, mixed> $t
     * @return array<string, mixed>
     */
    private function toFormValues(array $t): array
    {
        $p = is_array($t['prize_config'] ?? null) ? $t['prize_config'] : [];
        return [
            'uuid'                   => $t['uuid'],
            'name'                   => $t['name'],
            'short_name'             => (string) ($t['short_name'] ?? ''),
            'season_label'           => (string) ($t['season_label'] ?? ''),
            'format'                 => $t['format'],
            'ball_type'              => $t['ball_type'],
            'overs_per_innings'      => $t['overs_per_innings'],
            'balls_per_over'         => $t['balls_per_over'],
            'max_teams'              => $t['max_teams'],
            'wide_runs'              => $t['wide_runs'],
            'no_ball_runs'           => $t['no_ball_runs'],
            'free_hit_on_no_ball'    => $t['free_hit_on_no_ball'] ? 1 : 0,
            'super_over_enabled'     => $t['super_over_enabled'] ? 1 : 0,
            'points_win'             => $t['points_win'],
            'points_tie'             => $t['points_tie'],
            'points_no_result'       => $t['points_no_result'],
            'points_loss'            => $t['points_loss'],
            'nrr_all_out_full_quota' => $t['nrr_all_out_full_quota'] ? 1 : 0,
            'visibility'             => $t['visibility'],
            'start_date'             => (string) ($t['start_date'] ?? ''),
            'end_date'               => (string) ($t['end_date'] ?? ''),
            'registration_deadline'  => (string) ($t['registration_deadline'] ?? ''),
            'entry_fee'              => (string) ($t['entry_fee'] ?? '0'),
            'entry_fee_currency'     => (string) ($t['entry_fee_currency'] ?? 'INR'),
            'prize_total_pool'       => (string) ($p['total_pool'] ?? '0'),
            'prize_winner'           => (string) ($p['winner'] ?? ''),
            'prize_runner_up'        => (string) ($p['runner_up'] ?? ''),
            'prize_mvp'              => (string) ($p['mvp'] ?? ''),
            'prize_best_batter'      => (string) ($p['best_batter'] ?? ''),
            'prize_best_bowler'      => (string) ($p['best_bowler'] ?? ''),
            'prize_notes'            => (string) ($p['notes'] ?? ''),
            'description'            => (string) ($t['description'] ?? ''),
            'custom_rules'           => (string) ($t['custom_rules'] ?? ''),
        ];
    }
}
