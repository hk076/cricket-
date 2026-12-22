<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Services\DashboardService;
use App\Services\StreamingService;

/**
 * Phase 12 — Streaming & OBS Overlay Web Controller.
 */
final class StreamingController
{
    public function __construct(
        private readonly StreamingService $streaming = new StreamingService(),
        private readonly DashboardService $dashboard = new DashboardService()
    ) {
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $matchFilter = trim((string) ($request->query['match'] ?? ''));
        $hub = $this->streaming->getHubData($orgId, $matchFilter !== '' ? $matchFilter : null);
        $newOverlayToken = Session::get('new_obs_overlay_token');
        if ($newOverlayToken !== null) {
            Session::remove('new_obs_overlay_token');
        }

        return Response::view('streaming/index', [
            'title'           => 'Streaming & OBS Overlays — HK Cricket SaaS',
            'activeNav'       => 'streaming',
            'sidebarMenu'     => $this->dashboard->buildSidebarMenu(),
            'hub'             => $hub,
            'newOverlayToken' => is_string($newOverlayToken) ? $newOverlayToken : null,
            'canManage'       => TenantContext::hasPermission('overlay.tokens.manage') || TenantContext::hasPermission('matches.manage'),
            'flash'           => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $result = $this->streaming->create($orgId, $actorId, $request->body);

        if (!$result['ok']) {
            $firstErr = $result['message'];
            if (!empty($result['errors']) && is_array($result['errors'])) {
                foreach ($result['errors'] as $msgs) {
                    if (is_array($msgs) && isset($msgs[0])) {
                        $firstErr = (string) $msgs[0];
                        break;
                    }
                }
            }
            Session::flash('error', $firstErr);
            return Response::redirect('/streaming');
        }

        if (!empty($result['raw_token'])) {
            Session::put('new_obs_overlay_token', (string) $result['raw_token']);
        }
        Session::flash('success', $result['message']);
        return Response::redirect('/streaming');
    }

    public function toggle(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = (string) $request->param('uuid', '');
        $res = $this->streaming->toggleActive($orgId, $actorId, $uuid);
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        return Response::redirect('/streaming');
    }

    public function rotateToken(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = (string) $request->param('uuid', '');
        $expiryHours = (int) ($request->body['expiry_hours'] ?? 24);
        $res = $this->streaming->rotateOverlayToken($orgId, $actorId, $uuid, $expiryHours);
        if ($res['ok'] && !empty($res['raw_token'])) {
            Session::put('new_obs_overlay_token', (string) $res['raw_token']);
        }
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        return Response::redirect('/streaming');
    }

    public function delete(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = (string) $request->param('uuid', '');
        $res = $this->streaming->delete($orgId, $actorId, $uuid);
        Session::flash($res['ok'] ? 'success' : 'error', $res['message']);
        return Response::redirect('/streaming');
    }

    /**
     * Public standalone 3D OBS Browser Source Overlay (`/overlay/{token}`).
     */
    public function obsOverlay(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $payload = $this->streaming->getOverlayPayload($token);
        if ($payload === null) {
            return new Response('Overlay token is invalid, paused, or expired.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control'=> 'no-store',
            ]);
        }

        $bg = strtolower(trim((string) ($request->query['bg'] ?? 'transparent')));
        $theme = strtolower(trim((string) ($request->query['theme'] ?? 'navy')));
        $mode = strtolower(trim((string) ($request->query['mode'] ?? 'lower-third')));

        if (!in_array($bg, ['transparent', 'chroma', 'dark'], true)) {
            $bg = 'transparent';
        }
        if (!in_array($theme, ['navy', 'emerald', 'dark'], true)) {
            $theme = 'navy';
        }
        if (!in_array($mode, ['lower-third', 'corner-bug', 'full-3d'], true)) {
            $mode = 'lower-third';
        }

        return Response::view('overlay/broadcast', [
            'payload' => $payload,
            'token'   => $token,
            'bg'      => $bg,
            'theme'   => $theme,
            'mode'    => $mode,
        ], null, 200);
    }
}
