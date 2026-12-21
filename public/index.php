<?php

declare(strict_types=1);

/**
 * Cricket Tournament Management Platform
 * Developed by HK COMPUTERS – RUNIJA
 * Single Front Controller Entry Point
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\ErrorHandler;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;

// Force UTC internally as required by architecture rules
date_default_timezone_set('UTC');

// Register centralized error, exception, and fatal shutdown handler
ErrorHandler::register();

// Start hardened session for web & session-authenticated requests
Session::configure();

$request = Request::capture();
$router = new Router();

// Register route modules
require dirname(__DIR__) . '/routes/api.php';
require dirname(__DIR__) . '/routes/web.php';

$response = $router->dispatch($request);
$response->send();
