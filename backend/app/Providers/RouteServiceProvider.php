<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/curriculum.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    /**
     * Configure the rate limiters for the application.
     *
     * SECURITY: Enables sensible rate limits for all API endpoints.
     * Per-minute limits per IP/user:
     * - api:       120 requests/minute (general API)
     * - auth:      5  requests/minute (login)
     * - register:  3  requests/minute (registration)
     * - password:  3  requests/minute (password reset)
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        // Global API rate limit: 300 requests per minute per user.
        // (Was 120 — a single student page mount issues 10-20 calls (profile,
        // ads, categories, plans, questions, stats), so rapid navigation plus
        // retries tripped "Too Many Attempts." during normal study sessions.)
        RateLimiter::for('api', function (Request $request) {
            if ($request->user() && $request->user()->hasRole('admin')) {
                return Limit::perMinute(500);
            }
            return Limit::perMinute(300)
                ->by($request->user()?->id ?: $request->ip());
        });

        // Protected short-note content: per-user limit to deter automated
        // bulk extraction while leaving normal studying untouched.
        RateLimiter::for('short-notes', function (Request $request) {
            return Limit::perMinute((int) config('services.short_notes.rate_limit_per_minute', 30))
                ->by($request->user()?->id ?: $request->ip());
        });

        // Exam content delivery: students refetch questions on every mode
        // switch / page navigation (study ↔ test, back-and-forth), so the old
        // flat 10/min tripped "Too Many Attempts." within a minute of normal
        // use. Authenticated students get a comfortable 60/min keyed by user;
        // guests stay at 10/min per IP to keep scripted bank enumeration out.
        RateLimiter::for('exam-content', function (Request $request) {
            if ($request->user()) {
                return Limit::perMinute(60)->by('user:' . $request->user()->id);
            }
            return Limit::perMinute(10)->by('ip:' . $request->ip());
        });

        // Stricter limits for sensitive auth endpoints.
        //
        // The shared login form probes the student endpoint first and then the
        // staff endpoint for privileged roles. Numeric throttle:5,1 rules would
        // count both probes against one IP bucket, halving the attempts a
        // teacher actually gets. Keep a separate bucket per portal and key it
        // by email + IP so users behind the same network do not consume each
        // other's allowance.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($this->loginThrottleKey($request, 'student'));
        });

        RateLimiter::for('staff-login', function (Request $request) {
            return Limit::perMinute(5)->by($this->loginThrottleKey($request, 'staff'));
        });

        // Email verification resend: authenticated users only; small enough
        // to deter mail-bombing, generous enough for a misfired inbox.
        RateLimiter::for('verification-resend', function (Request $request) {
            return Limit::perHour(3)
                ->by($request->user()?->id ?: $request->ip());
        });
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(3)
                ->by($request->ip());
        });

        RateLimiter::for('password', function (Request $request) {
            return Limit::perMinute(3)
                ->by($request->input('email') ?: $request->ip());
        });

        // Per-endpoint rate limits for heavy/abuse-prone routes
        RateLimiter::for('analytics', function (Request $request) {
            return Limit::perMinute(30)
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('upload', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('ai', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('search', function (Request $request) {
            return Limit::perMinute(60)
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('premium', function (Request $request) {
            return Limit::perMinute(200)
                ->by($request->user()?->id ?: $request->ip());
        });
    }

    private function loginThrottleKey(Request $request, string $portal): string
    {
        $email = strtolower(trim((string) $request->input('email')));

        return sprintf(
            '%s-login|%s|%s',
            $portal,
            $request->ip(),
            $email !== '' ? $email : 'anonymous'
        );
    }
}
