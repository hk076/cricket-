<?php

declare(strict_types=1);

/**
 * Application Metadata & Design System Tokens
 */

return [
    'name'             => (string) env('APP_NAME', 'Cricket Tournament Management Platform'),
    'developer'        => 'HK COMPUTERS – RUNIJA',
    'founder'          => 'Hariom Kushwah',
    'tagline'          => 'WE DESIGN | WE DEVELOP | WE DELIVER',
    'version'          => '1.0.0-3d-phase12',
    'env'              => (string) env('APP_ENV', 'production'),
    'debug'            => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
    'url'              => rtrim((string) env('APP_URL', ''), '/'),
    'display_timezone' => (string) env('APP_TIMEZONE', 'Asia/Kolkata'),
    'internal_timezone'=> 'UTC',
    'key'              => (string) env('APP_KEY', ''),
    'design'           => [
        'primary'    => '#0B1F4D',
        'secondary'  => '#FF7A00',
        'turf'       => '#15803D',
        'background' => '#F5F7FB',
        'surface'    => '#FFFFFF',
    ],
];
