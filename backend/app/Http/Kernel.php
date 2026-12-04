<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        // \App\Http\Middleware\PreventRequestsDuringMaintenance::class, // DISABLED - causes 503 on LiteSpeed
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            // Global rate limiter: 120 requests/minute per IP/user
            // Returns HTTP 429 when exceeded — prevents AI timeout blocks from cascading
            // into 502/503 across all endpoints by rejecting excess requests early.
            'throttle:api',
            // Use Laravel's built-in HandleCors (in global middleware) instead of custom CORS middleware
            // to avoid duplicate header handling. Custom CORS logic is preserved in the global stack.
            \App\Http\Middleware\CaptureXSource::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\CacheResponseHeaders::class,
            \App\Http\Middleware\PerformanceMonitor::class,
            \App\Http\Middleware\ApiRequestLogging::class,
            \App\Http\Middleware\AddRequestId::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        // `guest.access` was the old per-request guest counter; it is kept as
        // an alias of the unified exam gate so no route can silently fall back
        // to the superseded rule.
        'guest.access' => \App\Http\Middleware\CheckExamAccess::class,
        'exam.access' => \App\Http\Middleware\CheckExamAccess::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Http\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'sanctum' => \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        'auth.sanctum' => \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        'auth.api' => \Illuminate\Auth\Middleware\Authenticate::class,
        'role' => \App\Http\Middleware\RoleMiddleware::class,
        'roles' => \App\Http\Middleware\MultiRoleMiddleware::class,
        'premium' => \App\Http\Middleware\CheckPremiumAccess::class,
        'xss.protection' => \App\Http\Middleware\XssProtectionMiddleware::class,
        'exam.category.auth' => \App\Http\Middleware\CheckExamCategoryAuth::class,
        'audience' => \App\Http\Middleware\CheckAudienceEntitlement::class,
        'department' => \App\Http\Middleware\CheckDepartmentAccess::class,
    ];
}
