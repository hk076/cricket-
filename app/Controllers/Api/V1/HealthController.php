<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class HealthController
{
    public function show(Request $request): Response
    {
        $dbConnected = Database::ping();

        return Response::json(
            success: true,
            message: 'Cricket Tournament Management Platform API v1 is online.',
            data: [
                'name'       => (string) Config::get('app.name'),
                'developer'  => (string) Config::get('app.developer'),
                'version'    => (string) Config::get('app.version'),
                'timezone'   => (string) Config::get('app.internal_timezone', 'UTC'),
                'database'   => $dbConnected ? 'connected' : 'not_configured',
                'phase'      => 'Phase 0 — Foundation & Architecture',
            ],
            statusCode: 200
        );
    }
}
