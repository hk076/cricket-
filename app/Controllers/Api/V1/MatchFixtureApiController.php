<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Repositories\TournamentRepository;
use App\Services\MatchService;
use App\Services\VenueService;

/**
 * Multi-Tenant Venues, Matches & Fixtures REST API (/api/v1/venues*, /api/v1/matches*, /api/v1/fixtures*).
 */
final class MatchFixtureApiController
{
    private VenueService $venues;
    private MatchService $matches;
    private TournamentRepository $tournaments;

    public function __construct()
    {
        $this->venues = new VenueService();
        $this->matches = new MatchService();
        $this->tournaments = new TournamentRepository();
    }

    public function listVenues(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $search = mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80);
        $status = (string) ($request->query['status'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($request->query['per_page'] ?? 12)));

        $result = $this->venues->repository()->list($orgId, $search, $status, $page, $perPage);
        return Response::json(true, 'Organization venues.', ['venues' => $result['items']], [], 200, [
            'page' => $page, 'per_page' => $perPage, 'total' => $result['total'],
            'total_pages' => max(1, (int) ceil($result['total'] / $perPage)),
        ]);
    }

    public function createVenue(Request $request): Response
    {
        $res = $this->venues->create(TenantContext::requireOrganizationId(), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['venue']) ? ['venue' => $res['venue']] : null, $res['errors'], $res['status_code']);
    }

    public function updateVenue(Request $request): Response
    {
        $res = $this->venues->update(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['venue']) ? ['venue' => $res['venue']] : null, $res['errors'], $res['status_code']);
    }

    public function deleteVenue(Request $request): Response
    {
        $res = $this->venues->deleteOrArchive(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['action']) ? ['action' => $res['action']] : null, [], $res['status_code']);
    }

    public function listMatches(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($request->query['per_page'] ?? 20)));
        $filters = [
            'search' => mb_substr(trim((string) ($request->query['search'] ?? '')), 0, 80),
            'status' => (string) ($request->query['status'] ?? 'all'),
        ];

        $tUuid = trim((string) ($request->query['tournament_uuid'] ?? ''));
        if ($tUuid !== '') {
            $t = $this->tournaments->findByUuid($orgId, $tUuid);
            if (!$t) {
                return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
            }
            $filters['tournament_id'] = (int) $t['id'];
        }

        $result = $this->matches->repository()->list($orgId, $filters, $page, $perPage);
        return Response::json(true, 'Organization matches.', ['matches' => $result['items']], [], 200, [
            'page' => $page, 'per_page' => $perPage, 'total' => $result['total'],
            'total_pages' => max(1, (int) ceil($result['total'] / $perPage)),
        ]);
    }

    public function createMatch(Request $request): Response
    {
        $res = $this->matches->create(TenantContext::requireOrganizationId(), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['match']) ? ['match' => $res['match']] : null, $res['errors'], $res['status_code']);
    }

    public function showMatch(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $match = $this->matches->repository()->findByUuid($orgId, trim((string) $request->param('uuid', '')));
        if (!$match) {
            return Response::json(false, 'Match not found in your organization.', null, [], 404);
        }
        $mid = (int) $match['id'];
        return Response::json(true, 'Match detail.', [
            'match'     => $match,
            'officials' => $this->matches->repository()->listOfficials($orgId, $mid),
            'players'   => $this->matches->repository()->listMatchPlayers($orgId, $mid),
            'innings'   => $this->matches->repository()->listInningsForMatch($orgId, $mid),
        ]);
    }

    public function updateMatch(Request $request): Response
    {
        $res = $this->matches->update(TenantContext::requireOrganizationId(), trim((string) $request->param('uuid', '')), $request->body, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['match']) ? ['match' => $res['match']] : null, $res['errors'], $res['status_code']);
    }

    public function updateStatus(Request $request): Response
    {
        $res = $this->matches->updateStatus(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            (string) ($request->body['status'] ?? ''),
            isset($request->body['status_notes']) ? (string) $request->body['status_notes'] : null,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], isset($res['match']) ? ['match' => $res['match']] : null, [], $res['status_code']);
    }

    public function saveToss(Request $request): Response
    {
        $res = $this->matches->saveTossSetup(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            (string) ($request->body['toss_winner_team_uuid'] ?? ''),
            (string) ($request->body['toss_decision'] ?? ''),
            (int) TenantContext::userId(),
            isset($request->body['batting_first_team_uuid']) ? (string) $request->body['batting_first_team_uuid'] : null
        );
        return Response::json($res['ok'], $res['message'], isset($res['batting_first_team_id']) ? ['batting_first_team_id' => $res['batting_first_team_id']] : null, [], $res['status_code']);
    }

    public function assignOfficial(Request $request): Response
    {
        $res = $this->matches->assignOfficial(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            $request->body,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function savePlayingXi(Request $request): Response
    {
        $xi = is_array($request->body['playing_xi'] ?? null) ? $request->body['playing_xi'] : [];
        $subs = is_array($request->body['substitutes'] ?? null) ? $request->body['substitutes'] : [];

        $res = $this->matches->savePlayingXi(
            TenantContext::requireOrganizationId(),
            trim((string) $request->param('uuid', '')),
            trim((string) ($request->body['team_uuid'] ?? '')),
            array_map('strval', $xi),
            array_map('strval', $subs),
            isset($request->body['captain_uuid']) ? trim((string) $request->body['captain_uuid']) : null,
            isset($request->body['vice_captain_uuid']) ? trim((string) $request->body['vice_captain_uuid']) : null,
            isset($request->body['wicket_keeper_uuid']) ? trim((string) $request->body['wicket_keeper_uuid']) : null,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }

    public function generateFixtures(Request $request): Response
    {
        $res = $this->matches->generateFixtures(
            TenantContext::requireOrganizationId(),
            $request->body,
            (int) TenantContext::userId()
        );
        return Response::json($res['ok'], $res['message'], $res['summary'] ?? null, [], $res['status_code']);
    }

    public function calendar(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $monthRaw = trim((string) ($request->query['month'] ?? gmdate('Y-m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthRaw)) {
            $monthRaw = gmdate('Y-m');
        }
        $firstDay = \DateTimeImmutable::createFromFormat('Y-m-d', $monthRaw . '-01', new \DateTimeZone('UTC'))
            ?: new \DateTimeImmutable('first day of this month', new \DateTimeZone('UTC'));
        $rows = $this->matches->repository()->listByMonth(
            $orgId,
            $firstDay->format('Y-m-d 00:00:00'),
            $firstDay->format('Y-m-t 23:59:59')
        );
        return Response::json(true, 'Fixture calendar.', ['month' => $monthRaw, 'matches' => $rows]);
    }
}
