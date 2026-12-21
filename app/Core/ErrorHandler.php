<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Centralized Error, Exception & Fatal Shutdown Handler
 * Converts PHP errors to ErrorException, logs structured diagnostics,
 * and returns safe JSON for /api/* or escaped HTML for web requests.
 */
final class ErrorHandler
{
    public static function register(): void
    {
        $debug = (bool) Config::get('app.debug', false);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(static function (Throwable $e) use ($debug): void {
            self::renderException($e, $debug);
        });

        register_shutdown_function(static function () use ($debug): void {
            $error = error_get_last();
            if ($error === null) {
                return;
            }
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            if (!in_array($error['type'], $fatalTypes, true)) {
                return;
            }
            $exception = new ErrorException(
                $error['message'],
                0,
                $error['type'],
                $error['file'],
                $error['line']
            );
            self::renderException($exception, $debug);
        });
    }

    private static function renderException(Throwable $e, bool $debug): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $isApi = str_starts_with($path, '/api/');

        Logger::error('Unhandled application error', [
            'type'    => $e::class,
            'message' => $e->getMessage(),
            'file'    => $e->getFile(),
            'line'    => $e->getLine(),
            'path'    => $path,
        ]);

        if (headers_sent()) {
            return;
        }

        if ($isApi) {
            Response::json(
                success: false,
                message: $debug ? $e->getMessage() : 'An unexpected server error occurred.',
                data: null,
                errors: [],
                statusCode: 500
            )->send();
            return;
        }

        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        $detail = $debug
            ? '<pre style="white-space:pre-wrap;background:#EEF2F9;padding:1rem;border-radius:0.5rem;">'
              . e($e->getMessage() . "\n\n" . $e->getTraceAsString()) . '</pre>'
            : '<p>Please try again later or contact the platform administrator.</p>';

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>500 — Server Error</title></head>'
            . '<body style="font-family:system-ui,sans-serif;background:#F5F7FB;color:#0B1F4D;padding:2rem;">'
            . '<div style="max-width:720px;margin:0 auto;background:#FFFFFF;padding:2rem;border-radius:0.75rem;border:1px solid #E2E8F0;">'
            . '<h1 style="margin-top:0;">500 — Internal Server Error</h1>' . $detail . '</div></body></html>';
    }
}
