<?php

declare(strict_types=1);

use App\Core\Response;

$resp = Response::json(
    success: true,
    message: 'OK',
    data: ['status' => 'healthy'],
    errors: [],
    statusCode: 201
);

assertSame(201, $resp->statusCode(), 'Response preserves HTTP status code');
$decoded = json_decode($resp->content(), true);
assertTrue(is_array($decoded), 'Response produces valid JSON');
assertSame(true, $decoded['success'] ?? null, 'JSON envelope includes success=true');
assertSame('OK', $decoded['message'] ?? null, 'JSON envelope includes message');
assertSame('healthy', $decoded['data']['status'] ?? null, 'JSON envelope includes data payload');
assertSame('v1', $decoded['meta']['api_version'] ?? null, 'JSON envelope includes api_version meta');
