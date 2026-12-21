<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\MatchRepository;
use App\Services\DashboardService;
use App\Services\Scoring\WicketValidator;
use App\Services\ScoringEngine;

/**
 * Mobile-First Live Cricket Scoring Web Controller.
 */
final class ScoringController
{
    private ScoringEngine $engine;
    private MatchRepository $matches;
    private DashboardService $dashboard;

    public function __construct()
    {
        $this->engine = new ScoringEngine();
        $this->matches = new MatchRepository();
        $this->dashboard = new DashboardService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $live = $this->matches->list($orgId, ['status' => 'live'], 1, 20);
        $inningsBreak = $this->matches->list($orgId, ['status' => 'innings_break'], 1, 10);
        $toss = $this->matches->list($orgId, ['status' => 'toss'], 1, 20);
        $scheduled = $this->matches->list($orgId, ['status' => 'scheduled'], 1, 20);

        return Response::view('scoring/index', [
            'title'        => 'Live Scoring Console — HK Cricket SaaS',
            'activeNav'    => 'live-scoring',
            'sidebarMenu'  => $this->dashboard->buildSidebarMenu(),
            'liveMatches'  => array_merge($live['items'], $inningsBreak['items']),
            'readyMatches' => array_merge($toss['items'], $scheduled['items']),
            'canScore'     => TenantContext::hasPermission('scoring.live'),
            'flash'        => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function panel(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = isset($request->query['innings']) ? trim((string) $request->query['innings']) : null;
        $data = $this->engine->getLiveMatchState($orgId, $uuid, $innUuid);

        if (!$data) {
            return Response::view('dashboard/module', [
                'title'       => 'Match Not Found — HK Cricket SaaS',
                'activeNav'   => 'live-scoring',
                'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
                'notFound'    => true,
                'forbidden'   => false,
                'module'      => null,
                'flash'       => Session::pullFlash(),
            ], 'layouts/dashboard', 404);
        }

        return Response::view('scoring/panel', [
            'title'          => 'Live Scorer: ' . $data['match']['team_a_short'] . ' vs ' . $data['match']['team_b_short'],
            'activeNav'      => 'live-scoring',
            'sidebarMenu'    => $this->dashboard->buildSidebarMenu(),
            'data'           => $data,
            'dismissalTypes' => WicketValidator::ALL_TYPES,
            'actorUserId'    => (int) TenantContext::userId(),
            'canScore'       => TenantContext::hasPermission('scoring.live'),
            'canCorrect'     => TenantContext::hasPermission('scoring.correct'),
            'isAssistant'    => !TenantContext::hasPermission('scoring.live') && TenantContext::hasPermission('scoring.assist'),
            'flash'          => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function startInnings(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->engine->startInnings($orgId, $uuid, $request->body, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        $innQ = !empty($res['innings_uuid']) ? '?innings=' . rawurlencode((string) $res['innings_uuid']) : '';
        return Response::redirect('/scoring/' . $uuid . $innQ);
    }

    public function takeOver(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = trim((string) ($request->body['innings_uuid'] ?? ''));
        $res = $this->engine->takeOverControl($orgId, $uuid, $innUuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid . ($innUuid !== '' ? '?innings=' . rawurlencode($innUuid) : ''));
    }

    public function recordBall(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = trim((string) ($request->body['innings_uuid'] ?? ''));
        $payload = $request->body;
        if (!empty($request->body['dismissal_type'])) {
            $payload['wicket'] = [
                'dismissal_type'              => (string) $request->body['dismissal_type'],
                'dismissed_player_id'         => (int) ($request->body['dismissed_player_id'] ?? 0),
                'fielder_player_id'           => !empty($request->body['fielder_player_id']) ? (int) $request->body['fielder_player_id'] : null,
                'assistant_fielder_player_id' => !empty($request->body['assistant_fielder_player_id']) ? (int) $request->body['assistant_fielder_player_id'] : null,
            ];
        }
        $res = $this->engine->recordBall($orgId, $uuid, $innUuid, $payload, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid . ($innUuid !== '' ? '?innings=' . rawurlencode($innUuid) : ''));
    }

    public function undo(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = trim((string) ($request->body['innings_uuid'] ?? ''));
        $reason = trim((string) ($request->body['reason'] ?? 'Undo last ball'));
        $res = $this->engine->undoLastBall($orgId, $uuid, $innUuid, $reason, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid . ($innUuid !== '' ? '?innings=' . rawurlencode($innUuid) : ''));
    }

    public function updatePlayers(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = trim((string) ($request->body['innings_uuid'] ?? ''));
        $res = $this->engine->updateActivePlayers(
            $orgId,
            $uuid,
            $innUuid,
            !empty($request->body['striker_player_id']) ? (int) $request->body['striker_player_id'] : null,
            !empty($request->body['non_striker_player_id']) ? (int) $request->body['non_striker_player_id'] : null,
            !empty($request->body['bowler_player_id']) ? (int) $request->body['bowler_player_id'] : null,
            (int) TenantContext::userId()
        );
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid . ($innUuid !== '' ? '?innings=' . rawurlencode($innUuid) : ''));
    }

    public function endInnings(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = trim((string) ($request->body['innings_uuid'] ?? ''));
        $res = $this->engine->endInnings($orgId, $uuid, $innUuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid);
    }

    public function startSuperOver(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->engine->startSuperOver($orgId, $uuid, (int) TenantContext::userId());
        Session::flash($res['ok'] ? 'success' : 'danger', $res['message']);
        return Response::redirect('/scoring/' . $uuid);
    }
}
