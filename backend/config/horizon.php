<?php

use Illuminate\Support\Str;



return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This value should match the domain used in your Horizon URL. By default,
    | Horizon will respond to all requests on the root domain of your app.
    |
    */

    'domain' => env('HORIZON_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This value sets the path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that this URI will not
    | be affected by Horizon's prefix configuration option.
    |
    */

    'path' => 'horizon',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This name should match a Redis connection defined in config/database.php.
    |
    */

    'redis' => [
        'connection' => 'default',
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Supervisor Names
    |--------------------------------------------------------------------------
    |
    | The following option determines the names of the queue supervisor links
    | used by Horizon. These supervisors are defined in your queue workers
    | configuration. In addition, you may define as many of these as needed.
    |
    */

    'prefix' => env('HORIZON_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_') . '_horizon_'),

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'emails', 'notifications', 'ai', 'heavy'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'maxProcesses' => 10,
                'maxTime' => 3600,
                'maxJobs' => 1000,
                'memory' => 128,
                'tries' => 3,
                'timeout' => 60,
                'nice' => 0,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'emails', 'notifications', 'ai', 'heavy'],
                'balance' => 'simple',
                'maxProcesses' => 3,
                'maxTime' => 3600,
                'maxJobs' => 1000,
                'memory' => 128,
                'tries' => 3,
                'timeout' => 60,
                'nice' => 0,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Middleware
    |--------------------------------------------------------------------------
    |
    | Job middleware that will run after each job is dispatched. This is
    | mainly for adding SLA or performance monitoring logic to your jobs.
    |
    */

    'jobMiddleware' => [
        // \App\Horizon\Middleware\MarkAsProcessing::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Worker Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will run on every worker that processes jobs.
    |
    */

    'workerMiddleware' => [
        // \App\Horizon\Middleware\PreventOverlapping::class,
    ],

];
