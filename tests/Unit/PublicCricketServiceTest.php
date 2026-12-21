<?php

declare(strict_types=1);

use App\Services\PublicCache;
use App\Services\PublicCricketService;

// ---------------------------------------------------------------------------
// 1. Required Run Rate (chasing, already won, exhausted balls, no target)
// ---------------------------------------------------------------------------
assertTrue(
    PublicCricketService::calculateRequiredRunRate(0, 50, 30, 120, 6) === null,
    'RRR is null when no target is set'
);
assertTrue(
    PublicCricketService::calculateRequiredRunRate(101, 101, 90, 120, 6) === 0.0,
    'RRR is 0.0 when chasing team has reached target'
);
assertTrue(
    PublicCricketService::calculateRequiredRunRate(101, 105, 90, 120, 6) === 0.0,
    'RRR is 0.0 when chasing team has surpassed target'
);
assertTrue(
    PublicCricketService::calculateRequiredRunRate(120, 100, 120, 120, 6) === null,
    'RRR is null when zero legal balls remain'
);
// Need 36 runs from 24 balls (4.0 overs) => RRR 9.00
assertTrue(
    PublicCricketService::calculateRequiredRunRate(150, 114, 96, 120, 6) === 9.0,
    'RRR 36 needed off 24 balls equals 9.00'
);
// Need 15 runs from 10 balls (1.4 overs) => 15 / (10/6) = 9.00
assertTrue(
    PublicCricketService::calculateRequiredRunRate(100, 85, 110, 120, 6) === 9.0,
    'RRR 15 needed off 10 balls equals 9.00'
);
// Non-standard 5-ball over: need 10 off 5 balls (1.0 over) => 10.00
assertTrue(
    PublicCricketService::calculateRequiredRunRate(60, 50, 20, 25, 5) === 10.0,
    'RRR respects configurable balls_per_over'
);

// ---------------------------------------------------------------------------
// 2. Poll Interval Selection
// ---------------------------------------------------------------------------
assertTrue(PublicCricketService::resolvePollIntervalMs('live') === 5000, 'Live match polls every 5s');
assertTrue(PublicCricketService::resolvePollIntervalMs('super_over') === 5000, 'Super over polls every 5s');
assertTrue(PublicCricketService::resolvePollIntervalMs('innings_break') === 15000, 'Innings break polls every 15s');
assertTrue(PublicCricketService::resolvePollIntervalMs('toss') === 15000, 'Toss polls every 15s');
assertTrue(PublicCricketService::resolvePollIntervalMs('scheduled') === 30000, 'Scheduled polls every 30s');
assertTrue(PublicCricketService::resolvePollIntervalMs('completed') === 0, 'Completed match stops polling');
assertTrue(PublicCricketService::resolvePollIntervalMs('tied') === 0, 'Tied match stops polling');
assertTrue(PublicCricketService::resolvePollIntervalMs('abandoned') === 0, 'Abandoned match stops polling');
assertTrue(PublicCricketService::resolvePollIntervalMs('no_result') === 0, 'No result stops polling');

// ---------------------------------------------------------------------------
// 3. Ball-by-Ball Commentary Generation
// ---------------------------------------------------------------------------
$names = [1 => 'Arjun Sharma', 2 => 'Rohan Verma', 3 => 'Vikram Patel'];
assertTrue(
    PublicCricketService::buildBallCommentary(
        ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'none', 'runs_batter' => 0, 'runs_extra' => 0, 'runs_penalty' => 0],
        [],
        $names
    ) === 'Rohan Verma to Arjun Sharma, no run.',
    'Dot ball commentary generated cleanly'
);
assertTrue(
    str_contains(
        PublicCricketService::buildBallCommentary(
            ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'none', 'runs_batter' => 4, 'runs_extra' => 0, 'runs_penalty' => 0],
            [],
            $names
        ),
        'FOUR!'
    ),
    'Boundary four commentary includes FOUR!'
);
assertTrue(
    str_contains(
        PublicCricketService::buildBallCommentary(
            ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'none', 'runs_batter' => 6, 'runs_extra' => 0, 'runs_penalty' => 0],
            [],
            $names
        ),
        'SIX!'
    ),
    'Boundary six commentary includes SIX!'
);
assertTrue(
    str_contains(
        PublicCricketService::buildBallCommentary(
            ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'wide', 'runs_batter' => 0, 'runs_extra' => 2, 'runs_penalty' => 0],
            [],
            $names
        ),
        '2 wides.'
    ),
    'Wide extras commentary reports run count'
);
assertTrue(
    str_contains(
        PublicCricketService::buildBallCommentary(
            ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'no_ball', 'runs_batter' => 2, 'runs_extra' => 1, 'runs_penalty' => 0],
            [],
            $names
        ),
        'no ball, 2 runs off the bat'
    ),
    'No ball with batter runs commentary is accurate'
);
assertTrue(
    str_contains(
        PublicCricketService::buildBallCommentary(
            ['bowler_player_id' => 2, 'striker_player_id' => 1, 'extra_type' => 'none', 'runs_batter' => 0, 'runs_extra' => 0, 'runs_penalty' => 0],
            [['dismissal_type' => 'caught', 'dismissed_player_id' => 1]],
            $names
        ),
        'OUT! Arjun Sharma (Caught).'
    ),
    'Wicket commentary identifies dismissed batter and type'
);
assertTrue(
    PublicCricketService::buildBallCommentary(
        ['bowler_player_id' => 2, 'striker_player_id' => 1, 'commentary_text' => 'Custom scorer note!'],
        [],
        $names
    ) === 'Custom scorer note!',
    'Custom commentary_text overrides generated line'
);

// ---------------------------------------------------------------------------
// 4. Privacy Stripping & Safe Media Path Validation
// ---------------------------------------------------------------------------
$dirty = [
    'name'            => 'Public Team',
    'email'           => 'secret@example.com',
    'phone'           => '9999999999',
    'manager_phone'   => '8888888888',
    'password_hash'   => '$2y$10$hash',
    'organization_id' => 42,
    'nested'          => [
        'player_name' => 'Test Player',
        'email'       => 'nested@example.com',
        'settings_json' => '{"internal":true}',
    ],
];
$clean = PublicCricketService::stripPrivateKeys($dirty);
assertTrue(!array_key_exists('email', $clean), 'stripPrivateKeys removes top-level email');
assertTrue(!array_key_exists('phone', $clean), 'stripPrivateKeys removes top-level phone');
assertTrue(!array_key_exists('manager_phone', $clean), 'stripPrivateKeys removes manager_phone');
assertTrue(!array_key_exists('password_hash', $clean), 'stripPrivateKeys removes password_hash');
assertTrue(!array_key_exists('organization_id', $clean), 'stripPrivateKeys removes organization_id');
assertTrue(!array_key_exists('email', $clean['nested']), 'stripPrivateKeys removes nested email');
assertTrue(!array_key_exists('settings_json', $clean['nested']), 'stripPrivateKeys removes nested settings_json');
assertTrue($clean['nested']['player_name'] === 'Test Player', 'stripPrivateKeys preserves safe fields');

assertTrue(PublicCricketService::safePublicMediaPath('/uploads/teams/a.png') === '/uploads/teams/a.png', 'Relative /uploads path allowed');
assertTrue(PublicCricketService::safePublicMediaPath('/../etc/passwd') === null, 'Path traversal blocked');
assertTrue(PublicCricketService::safePublicMediaPath('javascript:alert(1)') === null, 'javascript: URI blocked');
assertTrue(PublicCricketService::safePublicMediaPath('var/www/secret.png') === null, 'Non-root filesystem path blocked');

assertTrue(PublicCricketService::isValidUuid('550e8400-e29b-41d4-a716-446655440000') === true, 'Valid UUID accepted');
assertTrue(PublicCricketService::isValidUuid('not-a-uuid') === false, 'Invalid UUID rejected');

// ---------------------------------------------------------------------------
// 5. PublicCache Atomic Store, Read, Expiry & Forget
// ---------------------------------------------------------------------------
$tmpDir = sys_get_temp_dir() . '/hk_pub_cache_' . bin2hex(random_bytes(4));
$cache = new PublicCache($tmpDir);
$now = 1_700_000_000;
assertTrue($cache->set('test:live', ['score' => '120/3'], 5, $now) === true, 'PublicCache writes item');
assertTrue($cache->get('test:live', $now + 3) === ['score' => '120/3'], 'PublicCache returns fresh item');
assertTrue($cache->get('test:live', $now + 6) === null, 'PublicCache expires item after TTL');
$cache->set('test:forget', ['ok' => true], 60, $now);
$cache->forget('test:forget');
assertTrue($cache->get('test:forget', $now) === null, 'PublicCache forget deletes cached entry');
@rmdir($tmpDir);
