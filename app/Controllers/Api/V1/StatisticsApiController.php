<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Services\StatisticsService;

/**
 * Multi-Tenant Statistics, Scorecards, Points Table & Awards REST API v1.
 */
final class StatisticsApiController
{
    private StatisticsService $stats;

    public function __construct()
    {
        $this->stats = new StatisticsService();
    }

    public function matchScorecard(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $card = $this->stats->getMatchScorecard($orgId, $uuid);
        if (!$card) {
            return Response::json(false, 'Match scorecard not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Verified match scorecard.', $card);
    }

    public function pointsTable(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $data = $this->stats->getPointsTable($orgId, $uuid);
        if ($data['tournament'] === null) {
            return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Tournament points table and NRR.', $data);
    }

    public function statistics(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $data = $this->stats->getTournamentStatistics($orgId, $uuid);
        if ($data['tournament'] === null) {
            return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Tournament player and team statistics.', $data);
    }

    public function leaderboards(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $minBat = max(1, (int) ($request->query['min_innings'] ?? 1));
        $minBalls = max(1, (int) ($request->query['min_balls_faced'] ?? 1));
        $minBowled = max(1, (int) ($request->query['min_balls_bowled'] ?? 6));
        $data = $this->stats->getTournamentStatistics($orgId, $uuid, $minBat, $minBalls, $minBowled);
        if ($data['tournament'] === null) {
            return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Tournament leaderboards.', [
            'tournament'   => $data['tournament'],
            'leaderboards' => $data['leaderboards'],
        ]);
    }

    public function recalculate(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $res = $this->stats->recalculateTournament($orgId, $uuid, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], $res['summary'] ?? null, [], $res['status_code']);
    }

    public function listAwards(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $data = $this->stats->getAwardsPageData($orgId, $uuid);
        if ($data['tournament'] === null) {
            return Response::json(false, 'Tournament not found in your organization.', null, [], 404);
        }
        return Response::json(true, 'Tournament awards and suggestions.', [
            'awards'      => $data['awards'],
            'suggestions' => $data['suggestions'],
        ]);
    }

    public function createAward(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $payload = $request->body;
        $payload['tournament_uuid'] = trim((string) $request->param('uuid', ''));
        $res = $this->stats->createAward($orgId, $payload, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], isset($res['award_uuid']) ? ['award_uuid' => $res['award_uuid']] : null, [], $res['status_code']);
    }

    public function deleteAward(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $awardUuid = trim((string) $request->param('awardUuid', ''));
        $res = $this->stats->deleteAward($orgId, $awardUuid, (int) TenantContext::userId());
        return Response::json($res['ok'], $res['message'], null, [], $res['status_code']);
    }
}
