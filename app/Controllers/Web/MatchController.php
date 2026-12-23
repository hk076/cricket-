<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\TournamentRepository;
use App\Repositories\VenueRepository;
use App\Services\DashboardService;
use App\Services\FixtureGenerator;
use App\Services\MatchService;

/**
 * Multi-Tenant Match & Fixture Management Web Controller.
 */
final class MatchController
{
    private MatchService $matches;
    private TournamentRepository $tournaments;
    private VenueRepository $venues;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->matches = new MatchService();
        $this->tournaments = new TournamentRepository();
        $this->venues = new VenueRepository();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $filters = $this->extractFilters($orgId, $request);
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 15;

        $result = $this->matches->repository()->list($orgId, $filters['db'], $page, $perPage);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        return Response::view('matches/index', [
            'title'       => 'Matches — HK Cricket SaaS',
            'activeNav'   => 'matches',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $page,
            'totalPages'  => $totalPages,
            'filters'     => $filters['view'],
            'statuses'    => MatchService::ALLOWED_STATUSES,
            'tournaments' => $this->matches->repository()->listTournamentFormMeta($orgId),
            'venues'      => $this->venues->listAllActive($orgId),
            'canManage'   => TenantContext::hasPermission('matches.manage'),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function fixtures(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $filters = $this->extractFilters($orgId, $request);
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = 25;

        $result = $this->matches->repository()->list($orgId, $filters['db'], $page, $perPage);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));
        $tournMeta = $this->matches->repository()->listTournamentFormMeta($orgId);

        // Extract saved BYE schedules from selected tournament (or all active tournaments)
        $byeSummaries = [];
        $targetTournUuid = $filters['view']['tournament'];
        if ($targetTournUuid !== '') {
            $tRow = $this->tournaments->findByUuid($orgId, $targetTournUuid);
            if ($tRow) {
                $rules = json_decode((string) ($tRow['rules_json'] ?? '{}'), true);
                if (is_array($rules) && is_array($rules['fixture_metadata'] ?? null)) {
                    foreach ($rules['fixture_metadata'] as $meta) {
                        if (is_array($meta) && !empty($meta['byes'])) {
                            $byeSummaries[] = [
                                'tournament_name' => (string) $tRow['name'],
                                'mode'            => (string) ($meta['mode'] ?? ''),
                                'byes'            => $meta['byes'],
                            ];
                        }
                    }
                }
            }
        }

        return Response::view('fixtures/index', [
            'title'        => 'Fixtures & Generator — HK Cricket SaaS',
            'activeNav'    => 'fixtures',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'items'        => $result['items'],
            'total'        => $result['total'],
            'page'         => $page,
            'totalPages'   => $totalPages,
            'filters'      => $filters['view'],
            'statuses'     => MatchService::ALLOWED_STATUSES,
            'modes'        => FixtureGenerator::ALLOWED_MODES,
            'tournaments'  => $tournMeta,
            'venues'       => $this->venues->listAllActive($orgId),
            'byeSummaries' => $byeSummaries,
            'canManage'    => TenantContext::hasPermission('matches.manage'),
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function generateFixtures(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $result = $this->matches->generateFixtures($orgId, $request->body, (int) TenantContext::userId());
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        $tUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        return Response::redirect($tUuid !== '' ? '/fixtures?tournament=' . rawurlencode($tUuid) : '/fixtures');
    }

    public function calendar(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $nowLocalMonth = (new \DateTimeImmutable('now', app_tz()))->format('Y-m');
        $monthRaw = trim((string) ($request->query['month'] ?? $nowLocalMonth));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthRaw)) {
            $monthRaw = $nowLocalMonth;
        }

        // Calendar days are display-timezone (IST) days; query the matching UTC window.
        $firstDay = \DateTimeImmutable::createFromFormat('!Y-m-d', $monthRaw . '-01', app_tz())
            ?: new \DateTimeImmutable('first day of this month 00:00', app_tz());
        $daysInMonth = (int) $firstDay->format('t');
        $startWeekday = (int) $firstDay->format('w'); // 0 = Sun
        $utc = new \DateTimeZone('UTC');
        $monthStartUtc = $firstDay->setTimezone($utc)->format('Y-m-d H:i:s');
        $monthEndUtc = $firstDay->modify('+1 month')->modify('-1 second')->setTimezone($utc)->format('Y-m-d H:i:s');

        $tournUuid = trim((string) ($request->query['tournament'] ?? ''));
        $tournId = null;
        if ($tournUuid !== '') {
            $tRow = $this->tournaments->findByUuid($orgId, $tournUuid);
            if ($tRow) {
                $tournId = (int) $tRow['id'];
            } else {
                $tournUuid = '';
            }
        }

        $rows = $this->matches->repository()->listByMonth($orgId, $monthStartUtc, $monthEndUtc, $tournId);
        $byDay = [];
        foreach ($rows as $r) {
            $dayKey = utc_to_local((string) $r['scheduled_at_utc'], 'Y-m-d', false, '');
            $byDay[$dayKey][] = $r;
        }

        return Response::view('fixtures/calendar', [
            'title'        => 'Fixture Calendar — HK Cricket SaaS',
            'activeNav'    => 'fixtures',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'month'        => $monthRaw,
            'monthLabel'   => $firstDay->format('F Y'),
            'prevMonth'    => $firstDay->modify('-1 month')->format('Y-m'),
            'nextMonth'    => $firstDay->modify('+1 month')->format('Y-m'),
            'daysInMonth'  => $daysInMonth,
            'startWeekday' => $startWeekday,
            'byDay'        => $byDay,
            'totalMatches' => count($rows),
            'tournaments'  => $this->matches->repository()->listTournamentFormMeta($orgId),
            'selectedTourn'=> $tournUuid,
            'canManage'    => TenantContext::hasPermission('matches.manage'),
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showCreate(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $prefillTourn = trim((string) ($request->query['tournament'] ?? ''));

        return Response::view('matches/form', [
            'title'          => 'Create Match — HK Cricket SaaS',
            'activeNav'      => 'matches',
            'sidebarMenu'    => $this->dashboard->buildSidebarMenu(),
            'mode'           => 'create',
            'formAction'     => '/matches',
            'match'          => [
                'tournament_uuid'   => $prefillTourn,
                'overs_per_innings' => 20,
                'balls_per_over'    => 6,
                'status'            => 'scheduled',
                'visibility'        => 'public',
            ],
            'tournaments'    => $this->matches->repository()->listTournamentFormMeta($orgId),
            'venues'         => $this->venues->listAllActive($orgId),
            'orgMembers'     => $this->matches->repository()->listOrgMembersForOfficials($orgId),
            'statuses'       => MatchService::ALLOWED_STATUSES,
            'visibilities'   => MatchService::ALLOWED_VISIBILITIES,
            'errors'         => [],
            'flash'          => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $result = $this->matches->create($orgId, $request->body, (int) TenantContext::userId());
        if (!$result['ok']) {
            return Response::view('matches/form', [
                'title'        => 'Create Match — HK Cricket SaaS',
                'activeNav'    => 'matches',
                'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
                'mode'         => 'create',
                'formAction'   => '/matches',
                'match'        => $request->body,
                'tournaments'  => $this->matches->repository()->listTournamentFormMeta($orgId),
                'venues'       => $this->venues->listAllActive($orgId),
                'orgMembers'   => $this->matches->repository()->listOrgMembersForOfficials($orgId),
                'statuses'     => MatchService::ALLOWED_STATUSES,
                'visibilities' => MatchService::ALLOWED_VISIBILITIES,
                'errors'       => $result['errors'],
                'flash'        => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        $uuid = (string) ($result['match']['uuid'] ?? '');
        return Response::redirect($uuid !== '' ? '/matches/' . $uuid : '/matches');
    }

    public function show(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $match = $this->matches->repository()->findByUuid($orgId, $uuid);

        if (!$match) {
            return Response::view('dashboard/module', [
                'title'       => 'Match Not Found — HK Cricket SaaS',
                'activeNav'   => 'matches',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        $matchId = (int) $match['id'];
        $tournId = (int) $match['tournament_id'];
        $teamAId = (int) $match['team_a_id'];
        $teamBId = (int) $match['team_b_id'];

        $battingFirstId = MatchService::resolveBattingFirstTeamId(
            $teamAId,
            $teamBId,
            $match['toss_winner_team_id'] !== null ? (int) $match['toss_winner_team_id'] : null,
            $match['toss_decision'] !== null ? (string) $match['toss_decision'] : null
        );
        $battingFirstLabel = $battingFirstId === $teamAId
            ? (string) $match['team_a_name']
            : ($battingFirstId === $teamBId ? (string) $match['team_b_name'] : 'Not decided');

        $teamAPlayers = $this->matches->repository()->listMatchPlayers($orgId, $matchId, $teamAId);
        $teamBPlayers = $this->matches->repository()->listMatchPlayers($orgId, $matchId, $teamBId);

        return Response::view('matches/show', [
            'title'             => ($match['title'] ?: ($match['team_a_short'] . ' vs ' . $match['team_b_short'])) . ' — HK Cricket SaaS',
            'activeNav'         => 'matches',
            'sidebarMenu'       => $this->dashboard->buildSidebarMenu(),
            'match'             => $match,
            'battingFirstLabel' => $battingFirstLabel,
            'officials'         => $this->matches->repository()->listOfficials($orgId, $matchId),
            'officialRoles'     => MatchService::OFFICIAL_ROLES,
            'orgMembers'        => $this->matches->repository()->listOrgMembersForOfficials($orgId),
            'innings'           => $this->matches->repository()->listInningsForMatch($orgId, $matchId),
            'venues'            => $this->venues->listAllActive($orgId),
            'statuses'          => MatchService::ALLOWED_STATUSES,
            'teamAPlayers'      => $teamAPlayers,
            'teamBPlayers'      => $teamBPlayers,
            'teamASquad'        => $this->matches->repository()->listEligibleSquadForMatch($orgId, $tournId, $teamAId),
            'teamBSquad'        => $this->matches->repository()->listEligibleSquadForMatch($orgId, $tournId, $teamBId),
            'hasBalls'          => $this->matches->repository()->hasBallEvents($orgId, $matchId),
            'canManage'         => TenantContext::hasPermission('matches.manage'),
            'flash'             => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function showEdit(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $match = $this->matches->repository()->findByUuid($orgId, $uuid);
        if (!$match) {
            Session::flash('danger', 'Match not found in your organization.');
            return Response::redirect('/matches');
        }

        if (!empty($match['scheduled_at_utc'])) {
            $match['scheduled_at'] = utc_to_input((string) $match['scheduled_at_utc']);
        }

        return Response::view('matches/form', [
            'title'        => 'Edit Match — HK Cricket SaaS',
            'activeNav'    => 'matches',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'mode'         => 'edit',
            'formAction'   => '/matches/' . $uuid,
            'match'        => $match,
            'tournaments'  => $this->matches->repository()->listTournamentFormMeta($orgId),
            'venues'       => $this->venues->listAllActive($orgId),
            'orgMembers'   => [],
            'statuses'     => MatchService::ALLOWED_STATUSES,
            'visibilities' => MatchService::ALLOWED_VISIBILITIES,
            'errors'       => [],
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->matches->update($orgId, $uuid, $request->body, (int) TenantContext::userId());
        if (!$result['ok']) {
            if ($result['status_code'] === 404) {
                Session::flash('danger', $result['message']);
                return Response::redirect('/matches');
            }
            $existing = $this->matches->repository()->findByUuid($orgId, $uuid) ?? [];
            return Response::view('matches/form', [
                'title'        => 'Edit Match — HK Cricket SaaS',
                'activeNav'    => 'matches',
                'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
                'mode'         => 'edit',
                'formAction'   => '/matches/' . $uuid,
                'match'        => array_merge($existing, $request->body, ['uuid' => $uuid]),
                'tournaments'  => $this->matches->repository()->listTournamentFormMeta($orgId),
                'venues'       => $this->venues->listAllActive($orgId),
                'orgMembers'   => [],
                'statuses'     => MatchService::ALLOWED_STATUSES,
                'visibilities' => MatchService::ALLOWED_VISIBILITIES,
                'errors'       => $result['errors'],
                'flash'        => ['type' => 'danger', 'message' => $result['message']],
            ], 'layouts/dashboard', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/matches/' . $uuid);
    }

    public function updateStatus(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->matches->updateStatus(
            $orgId,
            $uuid,
            (string) ($request->body['status'] ?? ''),
            isset($request->body['status_notes']) ? (string) $request->body['status_notes'] : null,
            (int) TenantContext::userId()
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid);
    }

    public function reschedule(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->matches->reschedule(
            $orgId,
            $uuid,
            (string) ($request->body['scheduled_at'] ?? ''),
            isset($request->body['venue_uuid']) ? (string) $request->body['venue_uuid'] : null,
            isset($request->body['reason']) ? (string) $request->body['reason'] : null,
            (int) TenantContext::userId()
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid);
    }

    public function cancel(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->matches->cancel(
            $orgId,
            $uuid,
            (string) ($request->body['cancel_status'] ?? 'abandoned'),
            isset($request->body['reason']) ? (string) $request->body['reason'] : null,
            (int) TenantContext::userId()
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid);
    }

    public function saveToss(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->matches->saveTossSetup(
            $orgId,
            $uuid,
            (string) ($request->body['toss_winner_team_uuid'] ?? ''),
            (string) ($request->body['toss_decision'] ?? ''),
            (int) TenantContext::userId(),
            isset($request->body['batting_first_team_uuid']) ? (string) $request->body['batting_first_team_uuid'] : null
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid . '#toss');
    }

    public function assignOfficial(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->matches->assignOfficial($orgId, $uuid, $request->body, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid . '#officials');
    }

    public function removeOfficial(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $officialUuid = trim((string) $request->param('officialUuid', ''));
        $res = $this->matches->removeOfficial($orgId, $uuid, $officialUuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid . '#officials');
    }

    public function savePlayingXi(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $xi = is_array($request->body['playing_xi'] ?? null) ? $request->body['playing_xi'] : [];
        $subs = is_array($request->body['substitutes'] ?? null) ? $request->body['substitutes'] : [];

        $res = $this->matches->savePlayingXi(
            $orgId,
            $uuid,
            trim((string) ($request->body['team_uuid'] ?? '')),
            array_map('strval', $xi),
            array_map('strval', $subs),
            isset($request->body['captain_uuid']) ? trim((string) $request->body['captain_uuid']) : null,
            isset($request->body['vice_captain_uuid']) ? trim((string) $request->body['vice_captain_uuid']) : null,
            isset($request->body['wicket_keeper_uuid']) ? trim((string) $request->body['wicket_keeper_uuid']) : null,
            (int) TenantContext::userId()
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/matches/' . $uuid . '#squads');
    }

    /** @return array{db: array<string, mixed>, view: array<string, string>} */
    private function extractFilters(int $organizationId, Request $request): array
    {
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        if ($status !== 'all' && !MatchService::isValidStatus($status)) {
            $status = 'all';
        }
        $tournUuid = trim((string) ($request->query['tournament'] ?? ''));
        $venueUuid = trim((string) ($request->query['venue'] ?? ''));

        $db = ['search' => $search, 'status' => $status];
        if ($tournUuid !== '') {
            $t = $this->tournaments->findByUuid($organizationId, $tournUuid);
            if ($t) {
                $db['tournament_id'] = (int) $t['id'];
            } else {
                $tournUuid = '';
            }
        }
        if ($venueUuid !== '') {
            $v = $this->venues->findByUuid($organizationId, $venueUuid);
            if ($v) {
                $db['venue_id'] = (int) $v['id'];
            } else {
                $venueUuid = '';
            }
        }

        return [
            'db'   => $db,
            'view' => [
                'search'     => $search,
                'status'     => $status,
                'tournament' => $tournUuid,
                'venue'      => $venueUuid,
            ],
        ];
    }
}
