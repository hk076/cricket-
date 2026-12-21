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

// Load configuration modules
\App\Core\Config::load([
    'app'      => require CONFIG_PATH . '/app.php',
    'database' => require CONFIG_PATH . '/database.php',
    'security' => require CONFIG_PATH . '/security.php',
]);
