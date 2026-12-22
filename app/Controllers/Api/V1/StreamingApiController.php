<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\StreamingService;

/**
 * Phase 12 — Streaming Links & OBS Overlay API v1 Controller.
 */
final class StreamingApiController
{
    public function __construct(
        private readonly StreamingService $streaming = new StreamingService()
    ) {
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $matchUuid = trim((string) ($request->query['match'] ?? ''));
        $data = $this->streaming->getHubData($orgId, $matchUuid !== '' ? $matchUuid : null);
        return Response::json(true, 'Streaming links loaded.', $data['links']);
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $res = $this->streaming->create($orgId, $actorId, $request->body);
        if (!$res['ok']) {
            return Response::json(false, $res['message'], null, $res['errors'] ?? [], $res['status_code']);
        }
        return Response::json(true, $res['message'], [
            'uuid'      => $res['uuid'] ?? null,
            'raw_token' => $res['raw_token'] ?? null,
        ], [], 201);
    }

    public function toggle(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = (string) $request->param('uuid', '');
        $res = $this->streaming->toggleActive($orgId, $actorId, $uuid);
        return Response::json($res['ok'], $res['message'], ['is_active' => $res['is_active'] ?? null], [], $res['status_code']);
    }

    public function delete(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = (string) $request->param('uuid', '');
        $res = $this->streaming->delete($orgId, $actorId, $uuid);
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    /**
     * Read-only token-authenticated OBS overlay live polling endpoint.
     */
    public function overlayFeed(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $payload = $this->streaming->getOverlayPayload($token);
        if ($payload === null) {
            return Response::json(false, 'Overlay token is invalid, paused, or expired.', null, [], 404);
        }
        return Response::json(true, 'Overlay feed ready.', $payload);
    }
}
