<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Services\PublicCricketService;

/**
 * Public Read-Only Live Cricket Polling API v1 (Phase 10).
 *
 * Security:
 * - Read-only GET endpoints only. ZERO scoring/mutation endpoints exposed here.
 * - Exposes only public tournaments/matches in active organizations.
 * - Cache-Control headers tuned to match live polling cadence.
 */
final class PublicApiController
{
    public function __construct(
        private readonly PublicCricketService $service = new PublicCricketService()
    ) {
    }

    public function liveMatches(Request $request): Response
    {
        $search = trim((string) ($request->query['q'] ?? ''));
        $matches = $this->service->getLiveMatches($search);

        $json = json_encode([
            'success' => true,
            'message' => 'Live public matches retrieved.',
            'data'    => [
                'matches'          => $matches,
                'poll_interval_ms' => $matches !== [] ? 10000 : 30000,
                'updated_at_utc'   => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'errors'  => (object) [],
            'meta'    => (object) ['api_version' => 'v1', 'cached_ttl_sec' => PublicCricketService::CACHE_TTL_LIVE],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Response($json, 200, [
            'Content-Type'  => 'application/json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=5',
        ]);
    }

    public function matchCenter(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $compact = ($request->query['compact'] ?? '1') !== '0';
        $payload = $this->service->getLiveMatchCenter($uuid, $compact);

        if ($payload === null) {
            return Response::json(false, 'Match not found or not publicly visible.', null, [], 404);
        }

        $maxAge = ($payload['poll_interval_ms'] ?? 0) === 5000 ? 3 : 15;
        $json = json_encode([
            'success' => true,
            'message' => 'Live match center snapshot retrieved.',
            'data'    => $payload,
            'errors'  => (object) [],
            'meta'    => (object) ['api_version' => 'v1', 'cached_ttl_sec' => $maxAge],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Response($json, 200, [
            'Content-Type'  => 'application/json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=' . $maxAge,
        ]);
    }
}
