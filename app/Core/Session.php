<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function configure(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $cfg = (array) Config::get('security.session', []);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_name((string) ($cfg['name'] ?? 'HKCTM_SESSID'));
        session_set_cookie_params([
            'lifetime' => (int) ($cfg['lifetime'] ?? 7200),
            'path'     => (string) ($cfg['path'] ?? '/'),
            'domain'   => (string) ($cfg['domain'] ?? ''),
            'secure'   => (bool) ($cfg['secure'] ?? true),
            'httponly' => true,
            'samesite' => (string) ($cfg['samesite'] ?? 'Lax'),
        ]);

        session_start();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    public static function csrfToken(): string
    {
        $key = (string) Config::get('security.csrf.session_key', '_csrf_token');
        $token = $_SESSION[$key] ?? null;
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[$key] = $token;
        }
        return $token;
    }

    public static function rotateCsrf(): string
    {
        $key = (string) Config::get('security.csrf.session_key', '_csrf_token');
        $token = bin2hex(random_bytes(32));
        $_SESSION[$key] = $token;
        return $token;
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    /** @return array{type: string, message: string}|null */
    public static function pullFlash(): ?array
    {
        $flash = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        if (!is_array($flash) || empty($flash['message'])) {
            return null;
        }
        return [
            'type'    => (string) ($flash['type'] ?? 'info'),
            'message' => (string) $flash['message'],
        ];
    }

    public static function verifyCsrf(?string $submitted): bool
    {
        if ($submitted === null || $submitted === '') {
            return false;
        }
        $key = (string) Config::get('security.csrf.session_key', '_csrf_token');
        $expected = $_SESSION[$key] ?? '';
        return is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
    }
}
