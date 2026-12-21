<?php

declare(strict_types=1);

/**
 * Environment Configuration Template
 * Copy this file to config/env.php on local/Hostinger deployment.
 * NEVER commit config/env.php or real credentials to version control.
 */

return [
    'APP_NAME'      => 'Cricket Tournament Management Platform',
    'APP_ENV'       => 'local',        // local | staging | production
    'APP_DEBUG'     => true,           // MUST be false in production
    'APP_URL'       => 'http://localhost',
    'APP_TIMEZONE'  => 'Asia/Kolkata', // Display timezone; DB/internal stays UTC
    'APP_KEY'       => '',             // Set a 64-char random hex string via bin2hex(random_bytes(32))

    // Database (MySQL 8+ / MariaDB compatible, InnoDB, utf8mb4)
    'DB_HOST'       => '127.0.0.1',
    'DB_PORT'       => '3306',
    'DB_DATABASE'   => 'cricket_saas',
    'DB_USERNAME'   => '',
    'DB_PASSWORD'   => '',
    'DB_CHARSET'    => 'utf8mb4',

    // Session security
    'SESSION_NAME'      => 'HKCTM_SESSID',
    'SESSION_LIFETIME'  => 7200,       // seconds (2 hours)
    'SESSION_SECURE'    => false,      // MUST be true on HTTPS production
    'SESSION_SAMESITE'  => 'Lax',      // Lax | Strict

    // CORS allowlist for future Android / web clients (comma-separated origins, never *)
    'CORS_ALLOWED_ORIGINS' => '',

    // Rate limiting defaults (requests per window)
    'RATE_LIMIT_MAX'    => 120,
    'RATE_LIMIT_WINDOW' => 60,         // seconds

    // Auth token & login throttling settings
    'EMAIL_VERIFY_TTL_SECONDS'   => 86400, // 24 hours
    'PASSWORD_RESET_TTL_SECONDS' => 1800,  // 30 minutes
    'SESSION_IDLE_TTL_SECONDS'   => 1800,  // 30 minutes idle timeout
    'LOGIN_RATE_LIMIT_MAX'       => 10,    // max login attempts per window
    'LOGIN_RATE_LIMIT_WINDOW'    => 300,   // 5 minutes

    // Outbound email (Hostinger PHP mail() or disable locally)
    'MAIL_ENABLED'      => false,
    'MAIL_FROM_ADDRESS' => 'no-reply@example.com',
    'MAIL_FROM_NAME'    => 'HK Cricket SaaS',

    // Optional Web Push (VAPID) keys for PWA push notifications (Phase 11).
    // Leave blank if Web Push is not yet enabled; never commit real keys.
    'VAPID_PUBLIC_KEY'  => '',
    'VAPID_PRIVATE_KEY' => '',
];
