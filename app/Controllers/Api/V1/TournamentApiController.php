<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Services\TournamentService;

/**
 * Multi-Tenant Tournament Management REST API (/api/v1/tournaments/*).
 * NEVER reads organization_id from client input.
 */
final class TournamentApiController
{
    private TournamentService $tournaments;

    public function __construct()
    {
        $this->tournaments = new TournamentService();
    }

    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $format = (string) ($request->query['format'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 10)));

        $result = $this->tournaments->repository()->list($orgId, $search, $status, $format, $page, $perPage);
        $items = array_map([TournamentService::class, 'decorateTournament'], $result['items']);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        return Response::json(
            true,
            'Organization tournaments.',
            ['tournaments' => $items],
            [],
            200,
            [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $result['total'],
                'total_pages' => $totalPages,
            ]
        );
    }

    public function show(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $raw = $this->tournaments->repository()->findByUuid($orgId, $uuid);
        if (!$raw) {
            return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
        }

        $tournId = (int) $raw['id'];
        return Response::json(true, 'Tournament details.', [
            'tournament' => TournamentService::decorateTournament($raw),
            'stages'     => $this->tournaments->repository()->listStages($orgId, $tournId),
            'groups'     => $this->tournaments->repository()->listGroups($orgId, $tournId),
            'teams'      => $this->tournaments->repository()->listTournamentTeams($orgId, $tournId),
        ]);
    }

    public function store(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $result = $this->tournaments->create($orgId, $request->body, $userId);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'], $result['status_code']);
        }
        return Response::json(true, $result['message'], ['tournament' => $result['tournament']], [], 201);
    }

    public function update(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->update($orgId, $uuid, $request->body, $userId);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'], $result['status_code']);
        }
        return Response::json(true, $result['message'], ['tournament' => $result['tournament']]);
    }

    public function publish(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $targetStatus = trim((string) ($request->body['target_status'] ?? 'registration'));
        $result = $this->tournaments->publish($orgId, $uuid, $userId, $targetStatus);
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }

    public function archive(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->archive($orgId, $uuid, $userId);
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }

    public function addStage(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->addStage($orgId, $uuid, $request->body, $userId);
        return Response::json($result['ok'], $result['message'], isset($result['stage']) ? ['stage' => $result['stage']] : null, [], $result['status_code']);
    }

    public function createGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $result = $this->tournaments->createGroup($orgId, $uuid, $request->body, $userId);
        return Response::json($result['ok'], $result['message'], isset($result['group']) ? ['group' => $result['group']] : null, [], $result['status_code']);
    }

    public function updateGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $groupUuid = trim((string) $request->param('groupUuid', ''));
        $result = $this->tournaments->updateGroup($orgId, $uuid, $groupUuid, $request->body, $userId);
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }

    public function assignTeamToGroup(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $userId = (int) TenantContext::userId();
        $uuid = trim((string) $request->param('uuid', ''));
        $groupUuid = trim((string) $request->param('groupUuid', ''));
        $teamUuid = trim((string) ($request->body['team_uuid'] ?? ''));
        $result = $this->tournaments->assignTeamToGroup($orgId, $uuid, $groupUuid, $teamUuid, $userId);
        return Response::json($result['ok'], $result['message'], null, [], $result['status_code']);
    }
}
