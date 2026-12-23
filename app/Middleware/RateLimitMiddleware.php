<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use Throwable;

/**
 * Database-backed sliding-bucket rate limiter (Hostinger compatible — no Redis needed).
 */
final class RateLimitMiddleware
{
    public function __construct(
        private readonly ?int $maxRequests = null,
        private readonly ?int $windowSeconds = null,
        private readonly string $scope = 'global',
    ) {}

    public function handle(Request $request, callable $next): Response
    {
        $max = $this->maxRequests ?? (int) Config::get('security.rate_limit.max_requests', 120);
        $window = $this->windowSeconds ?? (int) Config::get('security.rate_limit.window_seconds', 60);
        $bucket = hash('sha256', $this->scope . '|' . $request->ip);

        try {
            $pdo = Database::connection();
            $now = utc_now();
            $expires = gmdate('Y-m-d H:i:s', time() + $window);

            $stmt = $pdo->prepare('SELECT request_count, expires_at FROM rate_limits WHERE bucket_key = :bucket LIMIT 1');
            $stmt->execute([':bucket' => $bucket]);
            $row = $stmt->fetch();

            if (!$row || (string) $row['expires_at'] <= $now) {
                $upsert = $pdo->prepare(
                    'INSERT INTO rate_limits (bucket_key, request_count, window_started_at, expires_at)
                     VALUES (:bucket, 1, :now, :expires)
                     ON DUPLICATE KEY UPDATE request_count = 1, window_started_at = VALUES(window_started_at), expires_at = VALUES(expires_at)'
                );
                $upsert->execute([':bucket' => $bucket, ':now' => $now, ':expires' => $expires]);
                return $next($request);
            }

            if ((int) $row['request_count'] >= $max) {
                if (!$request->expectsJson()) {
                    return Response::errorPage(
                        429,
                        'Too many attempts. Please wait ' . max(1, (int) ceil($window / 60)) . ' minute(s) and try again.',
                        $request,
                        null,
                        ['Retry-After' => (string) $window],
                    );
                }
                return Response::json(
                    success: false,
                    message: 'Too many requests. Please slow down.',
                    data: null,
                    errors: [],
                    statusCode: 429,
                    meta: ['retry_after_seconds' => $window]
                );
            }

            $inc = $pdo->prepare('UPDATE rate_limits SET request_count = request_count + 1 WHERE bucket_key = :bucket');
            $inc->execute([':bucket' => $bucket]);
        } catch (Throwable) {
            // Fail open in Phase 1 if database has not been configured/migrated yet
        }

        return $next($request);
    }
}
