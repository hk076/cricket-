<?php

declare(strict_types=1);

use App\Services\PushNotificationService;
use App\Services\ScoringEngine;

// ---------------------------------------------------------------------------
// 1. Offline Scoring Queue Deterministic Ordering
// ---------------------------------------------------------------------------
$unsorted = [
    ['event_uuid' => 'evt_c', 'client_seq' => 3, 'created_at_ms' => 1003, 'runs_batter' => 4],
    ['event_uuid' => 'evt_a', 'client_seq' => 1, 'created_at_ms' => 1001, 'runs_batter' => 1],
    ['event_uuid' => 'evt_b', 'client_seq' => 2, 'created_at_ms' => 1002, 'runs_batter' => 0],
];
$sorted = ScoringEngine::sortOfflineQueueEvents($unsorted);
assertTrue(count($sorted) === 3, 'sortOfflineQueueEvents keeps all valid event arrays');
assertTrue(
    $sorted[0]['event_uuid'] === 'evt_a'
    && $sorted[1]['event_uuid'] === 'evt_b'
    && $sorted[2]['event_uuid'] === 'evt_c',
    'sortOfflineQueueEvents orders strictly by client_seq ascending'
);

// Tie-breaking by created_at_ms and event_uuid
$ties = [
    ['event_uuid' => 'evt_z', 'client_seq' => 2, 'created_at_ms' => 5000],
    ['event_uuid' => 'evt_x', 'client_seq' => 2, 'created_at_ms' => 5000],
    ['event_uuid' => 'evt_y', 'client_seq' => 2, 'created_at_ms' => 4000],
];
$sortedTies = ScoringEngine::sortOfflineQueueEvents($ties);
assertTrue($sortedTies[0]['event_uuid'] === 'evt_y', 'sortOfflineQueueEvents breaks seq ties by created_at_ms');
assertTrue($sortedTies[1]['event_uuid'] === 'evt_x', 'sortOfflineQueueEvents breaks timestamp ties by event_uuid');
assertTrue($sortedTies[2]['event_uuid'] === 'evt_z', 'sortOfflineQueueEvents places higher uuid last on exact tie');

// ---------------------------------------------------------------------------
// 2. Push Subscription Validation & Endpoint Hash
// ---------------------------------------------------------------------------
$validHttps = PushNotificationService::validateSubscriptionInput([
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-123',
    'keys'     => ['p256dh' => 'BExampleP256dhKey', 'auth' => 'ExampleAuthSecret'],
    'device_label' => 'Pixel 9 Chrome',
]);
assertTrue($validHttps['ok'] === true, 'HTTPS push endpoint accepted');
assertTrue(
    ($validHttps['normalized']['endpoint_hash'] ?? '') === hash('sha256', 'https://fcm.googleapis.com/fcm/send/sample-token-123'),
    'Push subscription computes exact SHA-256 endpoint_hash'
);

$validLocal = PushNotificationService::validateSubscriptionInput([
    'endpoint' => 'http://localhost:8080/push-endpoint',
    'p256dh'   => 'LocalP256dh',
    'auth'     => 'LocalAuth',
]);
assertTrue($validLocal['ok'] === true, 'http://localhost endpoint permitted for local development');

$rejectRemoteHttp = PushNotificationService::validateSubscriptionInput([
    'endpoint' => 'http://example.com/push-endpoint',
    'p256dh'   => 'Key',
    'auth'     => 'Auth',
]);
assertTrue($rejectRemoteHttp['ok'] === false, 'Non-HTTPS remote push endpoint rejected');

$rejectMissingKeys = PushNotificationService::validateSubscriptionInput([
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-456',
    'keys'     => ['p256dh' => 'OnlyKey'],
]);
assertTrue($rejectMissingKeys['ok'] === false, 'Push subscription missing auth key rejected');

$rejectLongEndpoint = PushNotificationService::validateSubscriptionInput([
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . str_repeat('a', 520),
    'p256dh'   => 'Key',
    'auth'     => 'Auth',
]);
assertTrue($rejectLongEndpoint['ok'] === false, 'Push subscription exceeding 500 chars rejected');

// ---------------------------------------------------------------------------
// 3. Web App Manifest & Icons Contract Verification
// ---------------------------------------------------------------------------
$root = dirname(__DIR__, 2);
$manifestPath = $root . '/public/manifest.webmanifest';
assertTrue(is_file($manifestPath), 'manifest.webmanifest exists');
$manifest = json_decode((string) file_get_contents($manifestPath), true);
assertTrue(is_array($manifest), 'manifest.webmanifest is valid JSON');
assertTrue(($manifest['id'] ?? '') === '/', 'manifest defines stable id');
assertTrue(($manifest['start_url'] ?? '') === '/', 'manifest defines start_url');
assertTrue(($manifest['scope'] ?? '') === '/', 'manifest defines scope');
assertTrue(($manifest['display'] ?? '') === 'standalone', 'manifest display mode is standalone');
assertTrue(strlen((string) ($manifest['short_name'] ?? '')) <= 12 && strlen((string) ($manifest['short_name'] ?? '')) > 0, 'manifest short_name <= 12 chars');

$has192 = false;
$has512Any = false;
$has512Maskable = false;
$noCombinedPurpose = true;
foreach (($manifest['icons'] ?? []) as $icon) {
    $purpose = (string) ($icon['purpose'] ?? 'any');
    $sizes = (string) ($icon['sizes'] ?? '');
    $src = (string) ($icon['src'] ?? '');
    if (str_contains($purpose, 'any') && str_contains($purpose, 'maskable')) {
        $noCombinedPurpose = false;
    }
    if ($sizes === '192x192' && is_file($root . '/public' . $src)) {
        $has192 = true;
    }
    if ($sizes === '512x512' && $purpose === 'any' && is_file($root . '/public' . $src)) {
        $has512Any = true;
    }
    if ($sizes === '512x512' && $purpose === 'maskable' && is_file($root . '/public' . $src)) {
        $has512Maskable = true;
    }
}
assertTrue($has192, '192x192 PNG icon referenced in manifest and exists on disk');
assertTrue($has512Any, '512x512 any PNG icon referenced in manifest and exists on disk');
assertTrue($has512Maskable, '512x512 maskable PNG icon referenced in manifest and exists on disk');
assertTrue($noCombinedPurpose, 'Manifest keeps any and maskable icon purposes separate');
assertTrue(is_file($root . '/public/assets/icons/apple-touch-icon.png'), 'apple-touch-icon.png exists on disk');
assertTrue(is_file($root . '/public/offline.html'), 'offline.html fallback page exists');

// ---------------------------------------------------------------------------
// 4. Service Worker & Offline Queue Security Static Checks
// ---------------------------------------------------------------------------
$swContent = (string) file_get_contents($root . '/public/sw.js');
assertTrue(str_contains($swContent, "'/api/'"), 'sw.js explicitly bypasses /api/ requests');
assertTrue(str_contains($swContent, 'CLEAR_ALL_CACHES'), 'sw.js supports CLEAR_ALL_CACHES on sign-out');
assertTrue(str_contains($swContent, "OFFLINE_URL = '/offline.html'"), 'sw.js uses /offline.html fallback');

$offlineJsRaw = (string) file_get_contents($root . '/public/assets/js/offline_scoring.js');
$offlineJs = (string) preg_replace(['~/\*.*?\*/~s', '~//[^\n]*~'], '', $offlineJsRaw);
assertTrue(!str_contains($offlineJs, 'innerHTML'), 'offline_scoring.js contains zero innerHTML usage');
assertTrue(!str_contains($offlineJs, 'password'), 'offline_scoring.js never stores passwords in IndexedDB');
assertTrue(!str_contains($offlineJs, '_csrf_token'), 'offline_scoring.js does not persist CSRF token fields in IndexedDB');
