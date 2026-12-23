<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Repositories\PublicCricketRepository;
use App\Repositories\StreamingRepository;
use App\Services\Scoring\ScorecardRebuilder;
use App\Services\Scoring\StrikeAndOverCalculator;
use App\Services\Stats\PartnershipCalculator;

/**
 * Phase 12 — YouTube Live Integration & OBS Broadcast Overlay Service.
 *
 * Security Guarantees:
 * - Only allows safe HTTPS stream URLs (rejects javascript:, data:, http:, etc.).
 * - Extracts canonical YouTube 11-char video IDs for safe youtube-nocookie.com embeds.
 * - OBS overlay tokens are cryptographically random (192-bit), stored ONLY as SHA-256 hash.
 * - Overlay polling endpoints strip all private org/user/PII fields.
 */
final class StreamingService
{
    public const PLATFORMS = [
        'youtube'     => 'YouTube Live',
        'obs_overlay' => 'OBS Browser Overlay (3D)',
        'facebook'    => 'Facebook Live',
        'twitch'      => 'Twitch Stream',
        'custom'      => 'Custom HTTPS Stream',
    ];

    public function __construct(
        private readonly StreamingRepository $repo = new StreamingRepository(),
        private readonly PublicCricketRepository $publicRepo = new PublicCricketRepository(),
        private readonly PublicCache $cache = new PublicCache()
    ) {
    }

    /**
     * Extract a canonical 11-character YouTube video ID from standard watch, share, live, or embed URLs.
     */
    public static function extractYouTubeVideoId(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }
        $parts = parse_url($trimmed);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return null;
        }
        $host = strtolower((string) $parts['host']);
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) ($parts['path'] ?? '');
        $candidate = null;

        if ($host === 'youtu.be') {
            $seg = trim($path, '/');
            $candidate = explode('/', $seg)[0] ?? '';
        } elseif (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch' && !empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
                $candidate = isset($query['v']) && is_string($query['v']) ? $query['v'] : '';
            } elseif (preg_match('#^/(embed|live|shorts)/([A-Za-z0-9_-]{11})(?:/|$)#', $path, $m)) {
                $candidate = $m[2];
            }
        }

        if (is_string($candidate) && preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate)) {
            return $candidate;
        }
        return null;
    }

    /**
     * Return a safe privacy-enhanced YouTube embed URL if valid.
     */
    public static function buildYouTubeEmbedUrl(string $url): ?string
    {
        $id = self::extractYouTubeVideoId($url);
        if ($id === null) {
            return null;
        }
        return 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0&modestbranding=1';
    }

    /**
     * Validate a stream URL strictly (must be https://, max 500 chars, valid for platform).
     *
     * @return array{ok: bool, url?: string, message?: string}
     */
    public static function validateStreamUrl(string $platform, string $url): array
    {
        $clean = trim($url);
        if ($platform === 'obs_overlay') {
            return ['ok' => true, 'url' => ''];
        }
        if ($clean === '' || mb_strlen($clean) > 500) {
            return ['ok' => false, 'message' => 'A valid HTTPS stream URL is required (max 500 characters).'];
        }
        $parts = parse_url($clean);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            return ['ok' => false, 'message' => 'Only secure https:// stream URLs are permitted.'];
        }
        if (!filter_var($clean, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'message' => 'Stream URL format is invalid.'];
        }
        if ($platform === 'youtube' && self::extractYouTubeVideoId($clean) === null) {
            return ['ok' => false, 'message' => 'Enter a valid YouTube Live, watch, youtu.be, or embed HTTPS URL.'];
        }
        return ['ok' => true, 'url' => $clean];
    }

    public static function generateRawToken(): string
    {
        return 'hko_' . bin2hex(random_bytes(24));
    }

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', trim($rawToken));
    }

    public static function isValidRawTokenFormat(string $token): bool
    {
        return (bool) preg_match('/^hko_[a-f0-9]{48}$/', trim($token));
    }

    /**
     * Parse optional expiry hours into a UTC DATETIME string (or null for no expiry).
     */
    public static function resolveExpiryUtc(int $hours): ?string
    {
        if ($hours <= 0) {
            return null;
        }
        $clamped = min(2160, $hours); // Max 90 days
        return gmdate('Y-m-d H:i:s', time() + ($clamped * 3600));
    }

    /**
     * List organizer streaming hub data.
     *
     * @return array<string, mixed>
     */
    public function getHubData(int $organizationId, ?string $matchUuid = null): array
    {
        $links = $this->repo->listByOrganization($organizationId, $matchUuid);
        foreach ($links as &$link) {
            $link['embed_url'] = ($link['platform'] ?? '') === 'youtube' && !empty($link['stream_url'])
                ? self::buildYouTubeEmbedUrl((string) $link['stream_url'])
                : null;
        }
        unset($link);

        return [
            'links'     => $links,
            'matches'   => $this->repo->listMatchesForStreaming($organizationId),
            'platforms' => self::PLATFORMS,
            'filter'    => $matchUuid ?? '',
        ];
    }

    /**
     * Create a streaming link or OBS overlay token.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, uuid?: string, raw_token?: string|null, errors?: array<string, string[]>}
     */
    public function create(int $organizationId, int $actorUserId, array $input): array
    {
        $matchUuid = trim((string) ($input['match_uuid'] ?? ''));
        $platform = strtolower(trim((string) ($input['platform'] ?? 'youtube')));
        $label = trim((string) ($input['label'] ?? ''));
        $streamUrl = trim((string) ($input['stream_url'] ?? ''));
        $isPrimary = !empty($input['is_primary']) ? 1 : 0;
        $expiryHours = (int) ($input['expiry_hours'] ?? 24);

        $errors = [];
        if ($matchUuid === '' || !self::isValidUuid($matchUuid)) {
            $errors['match_uuid'][] = 'Select a valid match.';
        }
        if (!array_key_exists($platform, self::PLATFORMS)) {
            $errors['platform'][] = 'Select a valid streaming platform.';
        }
        if ($label === '') {
            $label = $platform === 'obs_overlay' ? '3D OBS Broadcast Overlay' : (self::PLATFORMS[$platform] ?? 'Live Stream');
        }
        if (mb_strlen($label) > 120) {
            $errors['label'][] = 'Label must be 120 characters or fewer.';
        }

        $urlCheck = self::validateStreamUrl($platform, $streamUrl);
        if (!$urlCheck['ok']) {
            $errors['stream_url'][] = $urlCheck['message'] ?? 'Invalid stream URL.';
        }

        if ($errors !== []) {
            return [
                'ok'          => false,
                'message'     => 'Please fix the highlighted streaming fields.',
                'status_code' => 422,
                'errors'      => $errors,
            ];
        }

        $match = $this->repo->findMatchByUuid($organizationId, $matchUuid);
        if ($match === null) {
            return [
                'ok'          => false,
                'message'     => 'Match not found in your organization.',
                'status_code' => 404,
            ];
        }

        $matchId = (int) $match['id'];
        $uuid = self::uuidV4();
        $rawToken = null;
        $tokenHash = null;
        $storedUrl = $platform === 'obs_overlay' ? null : (string) ($urlCheck['url'] ?? '');
        $expiresAtUtc = $platform === 'obs_overlay' ? self::resolveExpiryUtc($expiryHours) : null;

        if ($platform === 'obs_overlay') {
            $rawToken = self::generateRawToken();
            $tokenHash = self::hashToken($rawToken);
        }

        if ($isPrimary === 1) {
            $this->repo->clearPrimaryForMatch($organizationId, $matchId, $platform);
        }

        $this->repo->create([
            'uuid'               => $uuid,
            'organization_id'    => $organizationId,
            'match_id'           => $matchId,
            'platform'           => $platform,
            'label'              => $label,
            'stream_url'         => $storedUrl,
            'overlay_token_hash' => $tokenHash,
            'is_primary'         => $isPrimary,
            'is_active'          => 1,
            'expires_at_utc'     => $expiresAtUtc,
            'created_by_user_id' => $actorUserId,
        ]);

        $this->cache->forget('public:match:' . $matchUuid . ':f');
        $this->cache->forget('public:match:' . $matchUuid . ':c');

        Logger::audit('streaming.created', 'streaming_link', null, null, [
            'uuid'     => $uuid,
            'platform' => $platform,
            'match_id' => $matchId,
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => $platform === 'obs_overlay'
                ? 'OBS Overlay created! Copy your private overlay URL below (shown only once).'
                : 'Stream link added successfully.',
            'status_code' => 201,
            'uuid'        => $uuid,
            'raw_token'   => $rawToken,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int, is_active?: int} */
    public function toggleActive(int $organizationId, int $actorUserId, string $uuid): array
    {
        if (!self::isValidUuid($uuid)) {
            return ['ok' => false, 'message' => 'Invalid streaming link ID.', 'status_code' => 422];
        }
        $existing = $this->repo->findByUuid($organizationId, $uuid);
        if ($existing === null) {
            return ['ok' => false, 'message' => 'Streaming link not found.', 'status_code' => 404];
        }
        $next = !empty($existing['is_active']) ? 0 : 1;
        $this->repo->setActive($organizationId, $uuid, $next);

        Logger::audit('streaming.toggled', 'streaming_link', (int) $existing['id'], null, [
            'uuid'      => $uuid,
            'is_active' => $next,
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => $next === 1 ? 'Stream link activated.' : 'Stream link paused.',
            'status_code' => 200,
            'is_active'   => $next,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int, raw_token?: string} */
    public function rotateOverlayToken(int $organizationId, int $actorUserId, string $uuid, int $expiryHours = 24): array
    {
        if (!self::isValidUuid($uuid)) {
            return ['ok' => false, 'message' => 'Invalid overlay ID.', 'status_code' => 422];
        }
        $existing = $this->repo->findByUuid($organizationId, $uuid);
        if ($existing === null || (string) $existing['platform'] !== 'obs_overlay') {
            return ['ok' => false, 'message' => 'OBS overlay not found.', 'status_code' => 404];
        }

        $rawToken = self::generateRawToken();
        $newHash = self::hashToken($rawToken);
        $expiresAtUtc = self::resolveExpiryUtc($expiryHours);

        $this->repo->rotateTokenHash($organizationId, $uuid, $newHash, $expiresAtUtc);

        Logger::audit('streaming.token_rotated', 'streaming_link', (int) $existing['id'], null, [
            'uuid' => $uuid,
        ], $organizationId, $actorUserId);

        return [
            'ok'          => true,
            'message'     => 'OBS overlay token rotated! Previous overlay URLs are now revoked.',
            'status_code' => 200,
            'raw_token'   => $rawToken,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int} */
    public function delete(int $organizationId, int $actorUserId, string $uuid): array
    {
        if (!self::isValidUuid($uuid)) {
            return ['ok' => false, 'message' => 'Invalid streaming link ID.', 'status_code' => 422];
        }
        $existing = $this->repo->findByUuid($organizationId, $uuid);
        if ($existing === null) {
            return ['ok' => false, 'message' => 'Streaming link not found.', 'status_code' => 404];
        }
        $this->repo->delete($organizationId, $uuid);

        Logger::audit('streaming.deleted', 'streaming_link', (int) $existing['id'], null, [
            'uuid' => $uuid,
        ], $organizationId, $actorUserId);

        return ['ok' => true, 'message' => 'Streaming link removed.', 'status_code' => 200];
    }

    /**
     * Build a safe, privacy-free OBS Broadcast Overlay payload for a raw token.
     *
     * @return array<string, mixed>|null
     */
    public function getOverlayPayload(string $rawToken): ?array
    {
        if (!self::isValidRawTokenFormat($rawToken)) {
            return null;
        }
        $hash = self::hashToken($rawToken);
        $cacheKey = 'overlay:tok:' . substr($hash, 0, 24);
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $overlay = $this->repo->findActiveOverlayByTokenHash($hash);
        if ($overlay === null) {
            return null;
        }

        $orgId = (int) $overlay['organization_id'];
        $matchId = (int) $overlay['match_id'];
        $bpo = max(1, (int) ($overlay['balls_per_over'] ?? 6));

        $inningsRows = $this->publicRepo->listPublicInningsForMatch($orgId, $matchId);
        $activeInn = null;
        foreach ($inningsRows as $row) {
            if ((string) $row['status'] === 'in_progress') {
                $activeInn = $row;
            }
        }
        if ($activeInn === null && $inningsRows !== []) {
            $activeInn = $inningsRows[count($inningsRows) - 1];
        }

        $live = [
            'has_innings'     => false,
            'batting_team'    => '',
            'batting_short'   => '',
            'bowling_short'   => '',
            'score_text'      => '0/0',
            'overs_text'      => '0.0',
            'run_rate'        => 0.0,
            'required_rr'     => null,
            'target_runs'     => null,
            'runs_needed'     => null,
            'balls_remaining' => 0,
            'free_hit'        => false,
            'striker'         => null,
            'non_striker'     => null,
            'bowler'          => null,
            'last_six'        => [],
            'last_event'      => null,
            'partnership'     => null,
            'state_version'   => 0,
        ];

        if ($activeInn !== null) {
            $innId = (int) $activeInn['id'];
            $events = $this->publicRepo->listEventsForInnings($orgId, $innId);
            $dismissalsByEvent = $this->publicRepo->listDismissalsForInnings($orgId, $innId);

            $playerIds = [];
            foreach ($events as $ev) {
                $playerIds[] = (int) $ev['striker_player_id'];
                $playerIds[] = (int) $ev['non_striker_player_id'];
                $playerIds[] = (int) $ev['bowler_player_id'];
            }
            if (!empty($activeInn['striker_player_id'])) $playerIds[] = (int) $activeInn['striker_player_id'];
            if (!empty($activeInn['non_striker_player_id'])) $playerIds[] = (int) $activeInn['non_striker_player_id'];
            if (!empty($activeInn['current_bowler_player_id'])) $playerIds[] = (int) $activeInn['current_bowler_player_id'];

            $playerNames = $this->publicRepo->listPlayerNamesByIds($orgId, $playerIds);
            $rebuilt = ScorecardRebuilder::rebuild(
                $events,
                $dismissalsByEvent,
                $bpo,
                $playerNames,
                isset($activeInn['striker_player_id']) ? (int) $activeInn['striker_player_id'] : null,
                isset($activeInn['non_striker_player_id']) ? (int) $activeInn['non_striker_player_id'] : null,
                isset($activeInn['current_bowler_player_id']) ? (int) $activeInn['current_bowler_player_id'] : null
            );

            $st = $rebuilt['state'];
            $runs = (int) $st['total_runs'];
            $wkts = (int) $st['wickets_lost'];
            $legal = (int) $st['legal_balls'];
            $maxBalls = max(1, (int) ($activeInn['max_legal_balls'] ?? 120));
            $target = $activeInn['target_runs'] !== null ? (int) $activeInn['target_runs'] : null;
            $ballsLeft = max(0, $maxBalls - $legal);
            $runsNeeded = ($target !== null && $target > 0) ? max(0, $target - $runs) : null;
            $chaseLive = PublicCricketService::isChaseLive((string) ($overlay['status'] ?? ''), (string) ($activeInn['status'] ?? ''), $target, $runs, $ballsLeft, $wkts);
            $rrr = $chaseLive
                ? PublicCricketService::calculateRequiredRunRate((int) $target, $runs, $legal, $maxBalls, $bpo)
                : null;
            if (!$chaseLive) {
                $runsNeeded = null;
            }

            $sId = (int) ($st['striker_player_id'] ?? 0);
            $nsId = (int) ($st['non_striker_player_id'] ?? 0);
            $bwId = (int) ($st['current_bowler_player_id'] ?? 0);
            $striker = null;
            $nonStriker = null;
            foreach ($rebuilt['batting'] as $b) {
                if ((int) $b['player_id'] === $sId) $striker = $b;
                if ((int) $b['player_id'] === $nsId) $nonStriker = $b;
            }
            $bowler = null;
            foreach ($rebuilt['bowling'] as $bw) {
                if ((int) $bw['player_id'] === $bwId) $bowler = $bw;
            }

            $partnerships = PartnershipCalculator::calculate($events, $dismissalsByEvent, $bpo, $playerNames);
            $activePs = $partnerships !== [] ? $partnerships[count($partnerships) - 1] : null;

            $lastSix = [];
            $recent = array_slice($events, -6);
            $lastEvent = null;
            foreach ($recent as $ev) {
                $evId = (int) ($ev['id'] ?? 0);
                $evDism = $dismissalsByEvent[$evId] ?? [];
                $isWicket = $evDism !== [];
                $badge = ScorecardRebuilder::formatBallBadge(
                    (string) ($ev['extra_type'] ?? 'none'),
                    (int) ($ev['runs_batter'] ?? 0),
                    (int) ($ev['runs_extra'] ?? 0),
                    (int) ($ev['runs_penalty'] ?? 0),
                    $isWicket
                );
                $item = [
                    'seq'         => (int) ($ev['event_seq'] ?? 0),
                    'label'       => $badge,
                    'is_wicket'   => $isWicket,
                    'is_four'     => !empty($ev['is_boundary_four']),
                    'is_six'      => !empty($ev['is_boundary_six']),
                    'extra_type'  => (string) ($ev['extra_type'] ?? 'none'),
                    'runs_total'  => (int) ($ev['total_runs'] ?? 0),
                ];
                $lastSix[] = $item;
                $lastEvent = $item;
            }

            $live = [
                'has_innings'     => true,
                'batting_team'    => (string) ($activeInn['batting_team_name'] ?? ''),
                'batting_short'   => (string) ($activeInn['batting_team_short'] ?? ''),
                'bowling_short'   => (string) ($activeInn['bowling_team_short'] ?? ''),
                'score_text'      => $runs . '/' . $wkts,
                'overs_text'      => StrikeAndOverCalculator::formatOvers($legal, $bpo),
                'run_rate'        => (float) $st['run_rate'],
                'required_rr'     => $rrr,
                'target_runs'     => $target,
                'runs_needed'     => $runsNeeded,
                'balls_remaining' => $ballsLeft,
                'free_hit'        => !empty($st['free_hit_pending']),
                'striker'         => $striker,
                'non_striker'     => $nonStriker,
                'bowler'          => $bowler,
                'last_six'        => $lastSix,
                'last_event'      => $lastEvent,
                'partnership'     => $activePs,
                'state_version'   => (int) ($activeInn['state_version'] ?? count($events)),
            ];
        }

        $director = ['active_slate' => 'scorebar', 'show_sponsor_strip' => 1];
        $sponsors = [];
        try {
            $advRepo = new \App\Repositories\AdvancedSuiteRepository();
            $director = $advRepo->getDirectorState($orgId, $matchId);
            $sponsors = array_map(static fn (array $sp): array => [
                'name'    => (string) ($sp['name'] ?? ''),
                'tagline' => (string) ($sp['tagline'] ?? ''),
                'tier'    => (string) ($sp['tier'] ?? 'partner'),
                'color'   => (string) ($sp['logo_color'] ?? '#0B1F4D'),
            ], $advRepo->listSponsors($orgId, true));
        } catch (\Throwable) {
            // Optional table fallback before Migration 010
        }

        $payload = [
            'overlay_label'   => (string) ($overlay['label'] ?? 'Live Overlay'),
            'tournament_name' => (string) ($overlay['tournament_name'] ?? ''),
            'status'          => (string) ($overlay['status'] ?? 'scheduled'),
            'status_label'    => ucwords(str_replace('_', ' ', (string) ($overlay['status'] ?? 'scheduled'))),
            'result_summary'  => (string) ($overlay['result_summary'] ?? ''),
            'toss_winner'     => (string) ($overlay['toss_winner_name'] ?? ''),
            'toss_decision'   => (string) ($overlay['toss_decision'] ?? ''),
            'team_a_short'    => (string) ($overlay['team_a_short'] ?? 'TMA'),
            'team_a_name'     => (string) ($overlay['team_a_name'] ?? 'Team A'),
            'team_a_color'    => (string) ($overlay['team_a_color'] ?? '#0B1F4D'),
            'team_b_short'    => (string) ($overlay['team_b_short'] ?? 'TMB'),
            'team_b_name'     => (string) ($overlay['team_b_name'] ?? 'Team B'),
            'team_b_color'    => (string) ($overlay['team_b_color'] ?? '#FF7A00'),
            'venue_name'      => (string) ($overlay['venue_name'] ?? ''),
            'live'            => $live,
            'director'        => $director,
            'sponsors'        => $sponsors,
            'poll_interval_ms'=> in_array((string) $overlay['status'], ['live', 'innings_break', 'super_over', 'toss'], true) ? 3000 : 12000,
            'updated_at_utc'  => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        $this->cache->set($cacheKey, $payload, 2);
        return $payload;
    }

    /**
     * Get safe public stream embeds for a public match center page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPublicStreamsForMatch(int $organizationId, int $matchId): array
    {
        $rows = $this->repo->listActivePublicStreamsForMatch($organizationId, $matchId);
        $out = [];
        foreach ($rows as $row) {
            $platform = (string) ($row['platform'] ?? 'custom');
            $url = (string) ($row['stream_url'] ?? '');
            if ($url === '' || !str_starts_with(strtolower($url), 'https://')) {
                continue;
            }
            $out[] = [
                'uuid'       => (string) $row['uuid'],
                'platform'   => $platform,
                'label'      => (string) ($row['label'] ?? 'Live Stream'),
                'stream_url' => $url,
                'embed_url'  => $platform === 'youtube' ? self::buildYouTubeEmbedUrl($url) : null,
                'is_primary' => !empty($row['is_primary']),
            ];
        }
        return $out;
    }

    private static function isValidUuid(string $uuid): bool
    {
        return (bool) preg_match('/^[0-9a-fA-F-]{36}$/', $uuid);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
