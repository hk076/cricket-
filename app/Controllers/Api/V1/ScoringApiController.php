<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Services\ScoringEngine;

/**
 * Multi-Tenant Live Cricket Scoring REST API (/api/v1/scoring/*).
 */
final class ScoringApiController
{
    private ScoringEngine $engine;

    public function __construct()
    {
        $this->engine = new ScoringEngine();
    }

    public function state(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $innUuid = isset($request->query['innings']) ? trim((string) $request->query['innings']) : null;
        $data = $this->engine->getLiveMatchState($orgId, $uuid, $innUuid);
        if (!$data) {
            return Response::json(false, 'Match not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Live scoring state.', $data);
    }

    public function startInnings(Request $request): Response
    {
        $res = $this->engine->startInnings(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            $request->body,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], $res, [], $res['status_code']);
    }

    public function takeOver(Request $request): Response
    {
        $res = $this->engine->takeOverControl(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function recordBall(Request $request): Response
    {
        $res = $this->engine->recordBall(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            $request->body,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], $res, [], $res['status_code']);
    }

    public function undo(Request $request): Response
    {
        $res = $this->engine->undoLastBall(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            trim((string) ($request->body['reason'] ?? 'Undo last ball')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], $res, [], $res['status_code']);
    }

    public function correctBall(Request $request): Response
    {
        $res = $this->engine->correctBall(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            trim((string) ($request->body['event_uuid'] ?? '')),
            $request->body,
            trim((string) ($request->body['reason'] ?? 'Correction')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function updatePlayers(Request $request): Response
    {
        $res = $this->engine->updateActivePlayers(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            !empty($request->body['striker_player_id']) ? (int) $request->body['striker_player_id'] : null,
            !empty($request->body['non_striker_player_id']) ? (int) $request->body['non_striker_player_id'] : null,
            !empty($request->body['bowler_player_id']) ? (int) $request->body['bowler_player_id'] : null,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function endInnings(Request $request): Response
    {
        $res = $this->engine->endInnings(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function startSuperOver(Request $request): Response
    {
        $res = $this->engine->startSuperOver(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function syncOffline(Request $request): Response
    {
        $events = is_array($request->body['events'] ?? null) ? $request->body['events'] : [];
        $res = $this->engine->syncOfflineBatch(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['innings_uuid'] ?? '')),
            $events,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], (string) $res['message'], $res, [], (int) ($res['status_code'] ?? 200));
    }
}
