<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Services\PlayerService;
use App\Services\TeamService;

/**
 * Multi-Tenant Team & Player REST API (/api/v1/teams/*, /api/v1/players/*).
 */
final class TeamPlayerApiController
{
    private TeamService $teams;
    private PlayerService $players;

    public function __construct()
    {
        $this->teams = new TeamService();
        $this->players = new PlayerService();
    }

    public function listTeams(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 12)));

        $result = $this->teams->repository()->list($orgId, $search, $status, $page, $perPage);
        return Response::json(true, 'Organization teams.', ['teams' => $result['items']], [], 200, [
            'page' => $page, 'per_page' => $perPage, 'total' => $result['total'],
            'total_pages' => max(1, (int) ceil($result['total'] / $perPage)),
        ]);
    }

    public function createTeam(Request $request): Response
    {
        $res = $this->teams->create(TenantContext::requireOrganizationId(), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['team']) ? ['team' => $res['team']] : null, $res['errors'], $res['status_code']);
    }

    public function showTeam(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $team = $this->teams->repository()->findByUuid($orgId, trim((string) $request->param('uuid', '')));
        if (!$team) {
            return Response::json(false, 'Team not found in your organization.', null, [], 404);
        }
        $teamId = (int) $team['id'];
        return Response::json(true, 'Team profile.', [
            'team'        => $team,
            'squad'       => $this->teams->repository()->listSquad($orgId, $teamId, null, true),
            'tournaments' => $this->teams->repository()->listRegisteredTournaments($orgId, $teamId),
        ]);
    }

    public function updateTeam(Request $request): Response
    {
        $res = $this->teams->update(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['team']) ? ['team' => $res['team']] : null, $res['errors'], $res['status_code']);
    }

    public function deleteTeam(Request $request): Response
    {
        $res = $this->teams->deleteOrArchive(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['action']) ? ['action' => $res['action']] : null, [], $res['status_code']);
    }

    public function listPlayers(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $role = (string) ($request->query['role'] ?? 'all');
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 15)));

        $result = $this->players->repository()->list($orgId, $search, $role, $status, $page, $perPage);
        return Response::json(true, 'Organization players.', ['players' => $result['items']], [], 200, [
            'page' => $page, 'per_page' => $perPage, 'total' => $result['total'],
            'total_pages' => max(1, (int) ceil($result['total'] / $perPage)),
        ]);
    }

    public function createPlayer(Request $request): Response
    {
        $res = $this->players->create(TenantContext::requireOrganizationId(), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['player']) ? ['player' => $res['player']] : null, $res['errors'], $res['status_code']);
    }

    public function showPlayer(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $player = $this->players->repository()->findByUuid($orgId, trim((string) $request->param('uuid', '')));
        if (!$player) {
            return Response::json(false, 'Player not found in your organization.', null, [], 404);
        }
        $pid = (int) $player['id'];
        return Response::json(true, 'Player profile.', [
            'player'  => $player,
            'stats'   => $this->players->repository()->getCareerStats($orgId, $pid),
            'history' => $this->players->repository()->getMembershipHistory($orgId, $pid),
        ]);
    }

    public function updatePlayer(Request $request): Response
    {
        $res = $this->players->update(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['player']) ? ['player' => $res['player']] : null, $res['errors'], $res['status_code']);
    }

    public function addSquadPlayer(Request $request): Response
    {
        $res = $this->teams->addPlayerToSquad(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['player_uuid'] ?? '')),
            (int) TenantContext::userId(),
            isset($request->body['tournament_uuid']) ? (string) $request->body['tournament_uuid'] : null,
            isset($request->body['jersey_number']) && is_numeric($request->body['jersey_number']) ? (int) $request->body['jersey_number'] : null,
            !empty($request->body['is_wicket_keeper'])
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function setLeadership(Request $request): Response
    {
        $res = $this->teams->setSquadLeadership(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['player_uuid'] ?? '')),
            trim((string) ($request->body['role'] ?? '')),
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }
}
