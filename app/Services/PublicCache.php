<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Zero-dependency lightweight file cache for public cricket pages & live polling.
 * Uses SHA-256 keys, TTL expiry, and atomic tmp+rename writes so concurrent
 * polling requests never observe partial JSON payloads.
 */
final class PublicCache
{
    private string $cacheDir;

    public function __construct(?string $cacheDir = null)
    {
        if ($cacheDir !== null && $cacheDir !== '') {
            $this->cacheDir = rtrim($cacheDir, '/\\');
        } else {
            $base = defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__, 2) . '/storage';
            $this->cacheDir = rtrim($base, '/\\') . '/cache/public';
        }
    }

    /**
     * @return mixed|null Returns cached value if fresh, otherwise null
     */
    public function get(string $key, ?int $now = null): mixed
    {
        $path = $this->pathFor($key);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['expires_at']) || !array_key_exists('payload', $decoded)) {
            return null;
        }
        $ts = $now ?? time();
        if ((int) $decoded['expires_at'] < $ts) {
            @unlink($path);
            return null;
        }
        return $decoded['payload'];
    }

    public function set(string $key, mixed $payload, int $ttlSeconds = 10, ?int $now = null): bool
    {
        if ($ttlSeconds <= 0) {
            return false;
        }
        if (!$this->ensureDir()) {
            return false;
        }
        $ts = $now ?? time();
        $envelope = json_encode([
            'expires_at' => $ts + $ttlSeconds,
            'payload'    => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($envelope === false) {
            return false;
        }

        $target = $this->pathFor($key);
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $envelope, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * Retrieve cached payload or compute via loader and store with TTL.
     *
     * @template T
     * @param callable(): T $loader
     * @return T
     */
    public function remember(string $key, int $ttlSeconds, callable $loader): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $loader();
        $this->set($key, $value, $ttlSeconds);
        return $value;
    }

    public function forget(string $key): void
    {
        $path = $this->pathFor($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function pathFor(string $key): string
    {
        return $this->cacheDir . '/' . hash('sha256', $key) . '.json';
    }

    private function ensureDir(): bool
    {
        if (is_dir($this->cacheDir)) {
            return is_writable($this->cacheDir);
        }
        return @mkdir($this->cacheDir, 0755, true) && is_writable($this->cacheDir);
    }
}
