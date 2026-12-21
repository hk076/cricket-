<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;

/**
 * Web Push Subscription Service (Phase 11 PWA).
 * Reuses the existing `push_subscriptions` table (Migration 002) with zero new migrations.
 * Strictly validates HTTPS endpoints and stores SHA-256 endpoint hashes.
 */
final class PushNotificationService
{
    /**
     * Pure input validator for Web Push subscription payloads.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, normalized?: array<string, string>}
     */
    public static function validateSubscriptionInput(array $input): array
    {
        $endpoint = trim((string) ($input['endpoint'] ?? ''));
        $keys = is_array($input['keys'] ?? null) ? $input['keys'] : [];
        $p256dh = trim((string) ($input['p256dh'] ?? ($keys['p256dh'] ?? '')));
        $auth = trim((string) ($input['auth'] ?? ($keys['auth'] ?? '')));
        $deviceLabel = trim((string) ($input['device_label'] ?? 'Browser Device'));

        if ($endpoint === '' || strlen($endpoint) > 500) {
            return ['ok' => false, 'error' => 'Invalid push subscription endpoint length.'];
        }
        if (!filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Push subscription endpoint must be a valid URL.'];
        }
        $scheme = strtolower((string) (parse_url($endpoint, PHP_URL_SCHEME) ?? ''));
        $host = strtolower((string) (parse_url($endpoint, PHP_URL_HOST) ?? ''));
        $isLocalDev = ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true));
        if ($scheme !== 'https' && !$isLocalDev) {
            return ['ok' => false, 'error' => 'Push subscription endpoint must use HTTPS.'];
        }
        if ($p256dh === '' || strlen($p256dh) > 255) {
            return ['ok' => false, 'error' => 'Missing or invalid push public key (p256dh).'];
        }
        if ($auth === '' || strlen($auth) > 255) {
            return ['ok' => false, 'error' => 'Missing or invalid push auth secret (auth).'];
        }
        $deviceLabel = mb_substr($deviceLabel !== '' ? $deviceLabel : 'Browser Device', 0, 120);

        return [
            'ok' => true,
            'normalized' => [
                'endpoint_url'  => $endpoint,
                'endpoint_hash' => hash('sha256', $endpoint),
                'public_key'    => $p256dh,
                'auth_token'    => $auth,
                'device_label'  => $deviceLabel,
            ],
        ];
    }

    /**
     * Save or reactivate a user's Web Push subscription.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function subscribe(int $userId, ?int $organizationId, array $input): array
    {
        $check = self::validateSubscriptionInput($input);
        if (!$check['ok']) {
            return ['ok' => false, 'message' => (string) $check['error'], 'status_code' => 422];
        }
        $n = $check['normalized'];

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, user_id FROM push_subscriptions WHERE endpoint_hash = :ehash LIMIT 1'
        );
        $stmt->execute([':ehash' => $n['endpoint_hash']]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $upd = $pdo->prepare(
                'UPDATE push_subscriptions
                 SET user_id = :uid, organization_id = :org_id, public_key = :pkey,
                     auth_token = :auth_tok, device_label = :label, is_active = 1,
                     last_used_at = :now
                 WHERE id = :id'
            );
            $upd->execute([
                ':uid'      => $userId,
                ':org_id'   => $organizationId,
                ':pkey'     => $n['public_key'],
                ':auth_tok' => $n['auth_token'],
                ':label'    => $n['device_label'],
                ':now'      => utc_now(),
                ':id'       => (int) $existing['id'],
            ]);
        } else {
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));

            $ins = $pdo->prepare(
                'INSERT INTO push_subscriptions (
                    uuid, organization_id, user_id, endpoint_hash, endpoint_url,
                    public_key, auth_token, device_label, is_active, last_used_at
                ) VALUES (
                    :uuid, :org_id, :uid, :ehash, :eurl,
                    :pkey, :auth_tok, :label, 1, :now
                )'
            );
            $ins->execute([
                ':uuid'     => $uuid,
                ':org_id'   => $organizationId,
                ':uid'      => $userId,
                ':ehash'    => $n['endpoint_hash'],
                ':eurl'     => $n['endpoint_url'],
                ':pkey'     => $n['public_key'],
                ':auth_tok' => $n['auth_token'],
                ':label'    => $n['device_label'],
                ':now'      => utc_now(),
            ]);
        }

        Logger::info('pwa.push_subscribed', ['user_id' => $userId, 'org_id' => $organizationId]);
        return ['ok' => true, 'message' => 'Push notifications enabled for this device.', 'status_code' => 200];
    }

    /**
     * Deactivate a push endpoint strictly belonging to the authenticated user.
     *
     * @return array{ok: bool, message: string, status_code: int}
     */
    public function unsubscribe(int $userId, string $endpoint): array
    {
        $endpoint = trim($endpoint);
        if ($endpoint === '') {
            return ['ok' => false, 'message' => 'Endpoint is required.', 'status_code' => 422];
        }
        $hash = hash('sha256', $endpoint);
        $stmt = Database::connection()->prepare(
            'UPDATE push_subscriptions SET is_active = 0 WHERE user_id = :uid AND endpoint_hash = :ehash'
        );
        $stmt->execute([':uid' => $userId, ':ehash' => $hash]);

        return ['ok' => true, 'message' => 'Push notifications disabled for this device.', 'status_code' => 200];
    }

    /** @return array{active_devices: int, vapid_configured: bool, vapid_public_key: string} */
    public function statusForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM push_subscriptions WHERE user_id = :uid AND is_active = 1'
        );
        $stmt->execute([':uid' => $userId]);
        $count = (int) ($stmt->fetchColumn() ?: 0);
        $rawVapid = function_exists('env') ? env('VAPID_PUBLIC_KEY', '') : getenv('VAPID_PUBLIC_KEY');
        $vapidPub = trim((string) ($rawVapid ?: ''));

        return [
            'active_devices'   => $count,
            'vapid_configured' => $vapidPub !== '',
            'vapid_public_key' => $vapidPub,
        ];
    }
}
