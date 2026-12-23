<?php

declare(strict_types=1);

/**
 * Zero-Composer Application Bootstrap & PSR-4 Autoloader
 * Cricket Tournament Management Platform — HK COMPUTERS – RUNIJA
 */

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('CONFIG_PATH', BASE_PATH . '/config');
define('STORAGE_PATH', BASE_PATH . '/storage');

// Register lightweight PSR-4 autoloader for App\* namespace
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = APP_PATH . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// Load optional local environment config (never committed to git)
$envFile = CONFIG_PATH . '/env.php';
$GLOBALS['__APP_ENV'] = is_file($envFile) ? (require $envFile) : [];
if (!is_array($GLOBALS['__APP_ENV'])) {
    $GLOBALS['__APP_ENV'] = [];
}

if (!function_exists('env')) {
    /**
     * Resolve an environment setting from OS env first, then config/env.php, then default.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }
        if (array_key_exists($key, $GLOBALS['__APP_ENV'])) {
            return $GLOBALS['__APP_ENV'][$key];
        }
        return $default;
    }
}

if (!function_exists('e')) {
    /**
     * Context-safe HTML output escaping helper for PHP views.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_path')) {
    function base_path(string $relative = ''): string
    {
        return $relative === '' ? BASE_PATH : BASE_PATH . '/' . ltrim($relative, '/');
    }
}

if (!function_exists('utc_now')) {
    function utc_now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('app_tz')) {
    /** Display timezone (APP_TIMEZONE, default Asia/Kolkata). */
    function app_tz(): DateTimeZone
    {
        static $tz = null;
        if ($tz === null) {
            $name = (string) \App\Core\Config::get('app.display_timezone', 'Asia/Kolkata');
            try {
                $tz = new DateTimeZone($name !== '' ? $name : 'Asia/Kolkata');
            } catch (\Throwable) {
                $tz = new DateTimeZone('Asia/Kolkata');
            }
        }
        return $tz;
    }
}

if (!function_exists('local_to_utc')) {
    /**
     * Convert a local (display-timezone) date/time typed by an organizer
     * ("2026-12-25T19:30", "2026-12-25 19:30[:00]", "2026-12-25") to a UTC
     * MySQL DATETIME string. Returns null when unparseable.
     */
    function local_to_utc(?string $raw, string $dateOnlyTime = '09:00'): ?string
    {
        $val = str_replace('T', ' ', trim((string) $raw));
        if ($val === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            $val .= ' ' . $dateOnlyTime;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $val, app_tz());
            $errs = DateTimeImmutable::getLastErrors();
            if ($dt instanceof DateTimeImmutable && ($errs === false || ($errs['warning_count'] === 0 && $errs['error_count'] === 0))) {
                return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        return null;
    }
}

if (!function_exists('utc_to_local')) {
    /**
     * Format a stored UTC DATETIME in the display timezone.
     * Default output: "25 Dec 2026, 07:30 PM IST". Returns $fallback when empty/invalid.
     */
    function utc_to_local(?string $utc, string $format = 'd M Y, h:i A', bool $withZone = true, string $fallback = 'TBD'): string
    {
        $val = trim((string) $utc);
        if ($val === '' || str_starts_with($val, '0000-00-00')) {
            return $fallback;
        }
        try {
            $dt = new DateTimeImmutable(str_replace('T', ' ', $val), new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return $fallback;
        }
        $local = $dt->setTimezone(app_tz());
        return $local->format($format) . ($withZone ? ' ' . $local->format('T') : '');
    }
}

if (!function_exists('utc_to_input')) {
    /** UTC DATETIME -> value for <input type="datetime-local"> in the display timezone. */
    function utc_to_input(?string $utc): string
    {
        $out = utc_to_local($utc, 'Y-m-d\\TH:i', false, '');
        return $out;
    }
}

if (!function_exists('app_tz_label')) {
    /** Short label for the display timezone, e.g. "IST". */
    function app_tz_label(): string
    {
        return (new DateTimeImmutable('now', app_tz()))->format('T');
    }
}

// Load configuration modules
\App\Core\Config::load([
    'app'      => require CONFIG_PATH . '/app.php',
    'database' => require CONFIG_PATH . '/database.php',
    'security' => require CONFIG_PATH . '/security.php',
]);
