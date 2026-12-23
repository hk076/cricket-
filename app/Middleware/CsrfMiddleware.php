<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Verifies CSRF token on state-changing HTTP methods (POST, PUT, PATCH, DELETE).
 */
final class CsrfMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $headerName = (string) Config::get('security.csrf.header_name', 'X-CSRF-Token');
        $fieldName  = (string) Config::get('security.csrf.field_name', '_csrf_token');

        $token = $request->header($headerName) ?? (is_string($request->body[$fieldName] ?? null) ? $request->body[$fieldName] : null);

        if (!Session::verifyCsrf($token)) {
            if ($request->expectsJson()) {
                return Response::json(false, 'Invalid or missing CSRF token.', null, [], 419);
            }
            return Response::errorPage(419, 'Your session form expired. Please go back, refresh the page and try again.', $request);
        }

        return $next($request);
    }
}
