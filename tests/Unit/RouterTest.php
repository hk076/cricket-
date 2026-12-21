<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

$router = new Router();
$router->get('/api/v1/ping/{code}', static fn(Request $req): Response => Response::json(
    true,
    'pong',
    ['code' => $req->param('code')]
));

$okReq = new Request('GET', '/api/v1/ping/abc-1', [], [], ['accept' => 'application/json'], '127.0.0.1');
$okRes = $router->dispatch($okReq);
assertSame(200, $okRes->statusCode(), 'Router matches parameterized GET route');
$okBody = json_decode($okRes->content(), true);
assertSame('abc-1', $okBody['data']['code'] ?? null, 'Router extracts route parameter');

$notFoundReq = new Request('GET', '/api/v1/missing', [], [], ['accept' => 'application/json'], '127.0.0.1');
$notFoundRes = $router->dispatch($notFoundReq);
assertSame(404, $notFoundRes->statusCode(), 'Router returns JSON 404 for unknown API route');

$methodReq = new Request('POST', '/api/v1/ping/abc-1', [], [], ['accept' => 'application/json'], '127.0.0.1');
$methodRes = $router->dispatch($methodReq);
assertSame(405, $methodRes->statusCode(), 'Router returns JSON 405 for disallowed method');
