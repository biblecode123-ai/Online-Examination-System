<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter([
        'http://localhost:3000',
        'http://localhost:3001',
        'http://127.0.0.1:3000',
        'http://127.0.0.1:3001',
        'http://127.0.0.1:8000',
        'https://ofijan-cms.vercel.app',
        'https://ofijan-cms.barakaagroplc.com',
        'https://ofijan-new-front.vercel.app',
        'https://ofijan.com',
        'https://www.ofijan.com',
        // Online examination portal (student-facing exam app)
        'https://online-examination-system-olive.vercel.app',
        env('FRONTEND_URL'), // optional — set in .env for custom domains; never default to '*'
    ], fn($origin) => !empty($origin))),

    'allowed_origins_patterns' => [
        // Restrict to ofijan-cms previews only — NOT any *.vercel.app
        '/^https:\/\/ofijan-cms-.*\.vercel\.app$/',
        // Exam portal previews only — NOT any *.vercel.app
        '/^https:\/\/online-examination-system-.*\.vercel\.app$/',
        '/^http:\/\/localhost:\d+$/',
        '/^http:\/\/127\.0\.0\.1:\d+$/',
    ],

    'allowed_headers' => [
        'Content-Type',
        'Authorization',
        'X-Requested-With',
        'X-XSRF-TOKEN',
        'Accept',
        'Origin',
        'X-Auth-Token',
        'Access-Control-Request-Method',
        'Access-Control-Request-Headers',
        'X-API-Key',
    ],

    'exposed_headers' => [
        'X-Total-Count',
        'X-Page-Count',
        'X-Auth-Token',
        'Authorization',
    ],

    'max_age' => 86400,

    'supports_credentials' => true,
];
