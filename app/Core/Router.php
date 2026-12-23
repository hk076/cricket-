<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, params: string[], handler: callable|array, middleware: array}> */
    private array $routes = [];

    /** @param callable|array{0: class-string, 1: string} $handler @param array<int, object> $middleware */
    public function add(string $method, string $pattern, callable|array $handler, array $middleware = []): void
    {
        $normalized = '/' . trim($pattern, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        $paramNames = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$paramNames): string {
            $paramNames[] = $m[1];
            return '([a-zA-Z0-9_-]+)';
        }, $normalized);

        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => $normalized,
            'regex'      => '#^' . $regex . '$#',
            'params'     => $paramNames,
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    /** @param array<int, object> $middleware */
    public function get(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /** @param array<int, object> $middleware */
    public function post(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /** @param array<int, object> $middleware */
    public function put(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    /** @param array<int, object> $middleware */
    public function delete(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            if ($route['method'] !== $request->method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            array_shift($matches);
            $params = [];
            foreach ($route['params'] as $idx => $name) {
                $params[$name] = $matches[$idx] ?? null;
            }

            $req = $request->withRouteParams($params);
            $handler = $route['handler'];

            $core = static function (Request $r) use ($handler): Response {
                if (is_array($handler)) {
                    [$class, $method] = $handler;
                    $controller = new $class();
                    return $controller->{$method}($r);
                }
                return $handler($r);
            };

            $pipeline = array_reduce(
                array_reverse($route['middleware']),
                static fn(callable $next, object $mw): callable => static fn(Request $r): Response => $mw->handle($r, $next),
                $core
            );

            return $pipeline($req);
        }

        if ($allowedMethods !== []) {
            if ($request->expectsJson()) {
                return Response::json(false, 'Method not allowed.', null, [], 405, ['allowed' => array_values(array_unique($allowedMethods))]);
            }
            return Response::errorPage(405, 'This page does not accept that kind of request.', $request);
        }

        if ($request->expectsJson()) {
            return Response::json(false, 'Endpoint not found.', null, [], 404);
        }
        return Response::errorPage(404, 'The page you are looking for does not exist or has moved.', $request);
    }
}
