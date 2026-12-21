<?php

declare(strict_types=1);

/**
 * Security Configuration: Sessions, Password Hashing, CSRF, CORS, Rate Limiting
 */

$corsRaw = trim((string) env('CORS_ALLOWED_ORIGINS', ''));
$corsOrigins = $corsRaw === ''
    ? []
    : array_values(array_filter(array_map('trim', explode(',', $corsRaw))));

return [
    'session' => [
        'name'      => (string) env('SESSION_NAME', 'HKCTM_SESSID'),
        'lifetime'  => (int) env('SESSION_LIFETIME', 7200),
        'path'      => '/',
        'domain'    => '',
        'secure'    => filter_var(env('SESSION_SECURE', true), FILTER_VALIDATE_BOOLEAN),
        'httponly'  => true,
        'samesite'  => (string) env('SESSION_SAMESITE', 'Lax'),
    ],
    'password' => [
        // Prefer Argon2id when supported by the host PHP build, otherwise Bcrypt
        'algo' => defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT,
        'options' => defined('PASSWORD_ARGON2ID')
            ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]
            : ['cost' => 12],
    ],
    'csrf' => [
        'session_key' => '_csrf_token',
        'header_name' => 'X-CSRF-Token',
        'field_name'  => '_csrf_token',
    ],
    'cors' => [
        'allowed_origins' => $corsOrigins,
    ],
    'rate_limit' => [
        'max_requests'   => (int) env('RATE_LIMIT_MAX', 120),
        'window_seconds' => (int) env('RATE_LIMIT_WINDOW', 60),
    ],
    'auth' => [
        'email_verify_ttl'   => (int) env('EMAIL_VERIFY_TTL_SECONDS', 86400),
        'password_reset_ttl' => (int) env('PASSWORD_RESET_TTL_SECONDS', 1800),
        'session_idle_ttl'   => (int) env('SESSION_IDLE_TTL_SECONDS', 1800),
        'login_max_attempts' => (int) env('LOGIN_RATE_LIMIT_MAX', 10),
        'login_window_sec'   => (int) env('LOGIN_RATE_LIMIT_WINDOW', 300),
    ],
    'mail' => [
        'enabled'      => filter_var(env('MAIL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'from_address' => (string) env('MAIL_FROM_ADDRESS', 'no-reply@example.com'),
        'from_name'    => (string) env('MAIL_FROM_NAME', 'HK Cricket SaaS'),
    ],
    'overlay' => [
        'header_name' => 'X-Overlay-Token',
        'query_param' => 'token',
    ],
];
