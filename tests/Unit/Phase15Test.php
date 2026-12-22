<?php

declare(strict_types=1);

use App\Services\Phase15Helper;

// 1. Safe APK / Play Store URL Validation
assertSame('https://example.com/app.apk', Phase15Helper::validateSafeAppUrl('https://example.com/app.apk'), 'Allows valid HTTPS APK URL');
assertSame('/downloads/hk.apk', Phase15Helper::validateSafeAppUrl('/downloads/hk.apk'), 'Allows relative local APK path');
assertSame(null, Phase15Helper::validateSafeAppUrl('javascript:alert(1)'), 'Rejects javascript: URI');
assertSame(null, Phase15Helper::validateSafeAppUrl('//evil.com/app.apk'), 'Rejects protocol-relative URL');
assertSame(null, Phase15Helper::validateSafeAppUrl('http://insecure.example/app.apk'), 'Rejects insecure HTTP external URL');
assertSame(null, Phase15Helper::validateSafeAppUrl(''), 'Rejects empty string');

// 2. Sponsor CTR% Calculation
assertSame(0.0, Phase15Helper::calculateCtr(0, 10), 'CTR handles zero impressions');
assertSame(12.5, Phase15Helper::calculateCtr(200, 25), 'CTR computes 12.5% accurately');

// 3. Fan Poll Percentages
$pEmpty = Phase15Helper::calculatePollPercentages(0, 0, 0, true);
assertSame(0, $pEmpty['total'], 'Empty poll total is 0');
$p2 = Phase15Helper::calculatePollPercentages(3, 1, 0, false);
assertSame(4, $p2['total'], 'Two-option poll total is 4');
assertSame(75, $p2['pct_a'], 'Option A is 75%');
assertSame(25, $p2['pct_b'], 'Option B is 25%');
$p3 = Phase15Helper::calculatePollPercentages(5, 3, 2, true);
assertSame(100, $p3['pct_a'] + $p3['pct_b'] + $p3['pct_c'], 'Three-option poll sums to 100%');

// 4. Official & Venue Clash Detection
$noClash = Phase15Helper::detectOfficialClashes([
    ['id' => 1, 'match_id' => 10, 'official_name' => 'Ramesh', 'official_role' => 'umpire_1', 'venue_name' => 'Ground A', 'slot_start_utc' => '2026-12-25 09:00:00', 'slot_end_utc' => '2026-12-25 12:00:00'],
    ['id' => 2, 'match_id' => 11, 'official_name' => 'Ramesh', 'official_role' => 'umpire_1', 'venue_name' => 'Ground A', 'slot_start_utc' => '2026-12-25 13:00:00', 'slot_end_utc' => '2026-12-25 16:00:00'],
]);
assertSame(0, count($noClash['clashes']), 'Non-overlapping slots have zero clashes');

$officialClash = Phase15Helper::detectOfficialClashes([
    ['id' => 1, 'match_id' => 10, 'official_name' => 'Ramesh', 'official_role' => 'umpire_1', 'venue_name' => 'Ground A', 'slot_start_utc' => '2026-12-25 09:00:00', 'slot_end_utc' => '2026-12-25 12:00:00'],
    ['id' => 2, 'match_id' => 11, 'official_name' => 'ramesh', 'official_role' => 'umpire_2', 'venue_name' => 'Ground B', 'slot_start_utc' => '2026-12-25 11:00:00', 'slot_end_utc' => '2026-12-25 14:00:00'],
]);
assertSame(1, count($officialClash['clashes']), 'Detects double-booked official case-insensitively');
assertSame('official', $officialClash['clashes'][0]['type'], 'Flags clash type as official');
assertTrue(isset($officialClash['conflict_ids'][1], $officialClash['conflict_ids'][2]), 'Flags both conflicting assignment IDs');

$venueClash = Phase15Helper::detectOfficialClashes([
    ['id' => 3, 'match_id' => 20, 'official_name' => 'Suresh', 'official_role' => 'umpire_1', 'venue_name' => 'Main Stadium', 'slot_start_utc' => '2026-12-26 10:00:00', 'slot_end_utc' => '2026-12-26 13:00:00'],
    ['id' => 4, 'match_id' => 21, 'official_name' => 'Mahesh', 'official_role' => 'umpire_1', 'venue_name' => 'Main Stadium', 'slot_start_utc' => '2026-12-26 12:00:00', 'slot_end_utc' => '2026-12-26 15:00:00'],
]);
assertSame(1, count($venueClash['clashes']), 'Detects overlapping ground clash');
assertSame('venue', $venueClash['clashes'][0]['type'], 'Flags clash type as venue');

// 5. Knockout Bracket Grouping
$bracket = Phase15Helper::buildKnockoutBracket([
    ['id' => 1, 'stage_name' => 'League Stage'],
    ['id' => 2, 'stage_name' => 'Quarter-Final 1'],
    ['id' => 3, 'stage_name' => 'Semi-Final 1'],
    ['id' => 4, 'stage_name' => 'Grand Final'],
]);
assertSame(1, count($bracket['league']), 'Bracket groups league match');
assertSame(1, count($bracket['quarter_finals']), 'Bracket groups quarter-final');
assertSame(1, count($bracket['semi_finals']), 'Bracket groups semi-final');
assertSame(1, count($bracket['finals']), 'Bracket groups final');

// 6. WhatsApp Share Text & UUID
$wa = Phase15Helper::buildWhatsAppShareText('Runija XI', 'Ujjain', '160/3 (16.4)', 'Live', 'https://example.com/match/1');
assertTrue(str_contains($wa, 'Runija XI vs Ujjain'), 'WhatsApp text includes team matchup');
assertTrue(str_contains($wa, '160/3 (16.4)'), 'WhatsApp text includes score');
$uuid = Phase15Helper::buildUuidV4();
assertTrue((bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid), 'Generates valid UUIDv4');
