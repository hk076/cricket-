<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\PushNotificationService;

/**
 * Authenticated Web Push Subscription REST API v1 (Phase 11 PWA).
 * Never caches responses; derives user_id and org_id strictly from server session.
 */
final class PushApiController
{
    public function __construct(
        private readonly PushNotificationService $service = new PushNotificationService()
    ) {
    }

    public function status(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id', 0);
        if ($userId <= 0) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        return Response::json(true, 'Push notification status.', $this->service->statusForUser($userId));
    }

    public function subscribe(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id', 0);
        if ($userId <= 0) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        $orgRaw = Session::get('auth_org_id');
        $orgId = null;
        if (is_int($orgRaw) && $orgRaw > 0) {
            $stmt = \App\Core\Database::connection()->prepare(
                'SELECT om.organization_id
                 FROM organization_members om
                 INNER JOIN organizations o ON o.id = om.organization_id
                 WHERE om.user_id = :uid
                   AND om.organization_id = :oid
                   AND om.status = \'active\'
                   AND o.status = \'active\'
                 LIMIT 1'
            );
            $stmt->execute([':uid' => $userId, ':oid' => $orgRaw]);
            if ($stmt->fetchColumn() !== false) {
                $orgId = $orgRaw;
            }
        }

        $res = $this->service->subscribe($userId, $orgId, $request->body);
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function unsubscribe(Request $request): Response
    {
        $userId = (int) Session::get('auth_user_id', 0);
        if ($userId <= 0) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        $endpoint = (string) ($request->body['endpoint'] ?? '');
        $res = $this->service->unsubscribe($userId, $endpoint);
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }
}
