<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F-4 regression: forgot-password must never reveal account existence.
 *
 * Found via a production E2E audit: Laravel's password broker answers
 * INVALID_USER for unknown emails, and the controllers mapped every
 * non-sent/non-throttled status to HTTP 500 — while known emails received
 * HTTP 200. That deterministic 200-vs-500 differential is an enumeration
 * oracle. Both the v1 and legacy endpoints must answer identically.
 */
class PasswordResetEnumerationTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated test DB. Fixtures
        // are transaction-isolated and rolled back on teardown. CI and normal
        // runs never set this and take the standard RefreshDatabase path.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        } catch (\BadMethodCallException) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        // The broker sends a real notification for known addresses; array
        // mailer keeps that in-memory. Route throttling is orthogonal to the
        // enumeration contract under test and would couple these assertions
        // to limiter state from earlier tests.
        config(['mail.default' => 'array']);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    public function test_v1_forgot_password_answers_identically_for_known_and_unknown_emails(): void
    {
        User::factory()->create([
            'email' => 'known-user@example.com',
            'role_id' => $this->roleId('student'),
        ]);

        $known = $this->postJson('/api/v1/forgot-password', ['email' => 'known-user@example.com']);
        $unknown = $this->postJson('/api/v1/forgot-password', ['email' => 'ghost-user@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame(
            $known->json('message'),
            $unknown->json('message'),
            'Known and unknown emails must receive the identical response message'
        );
    }

    public function test_legacy_forgot_password_answers_identically_for_known_and_unknown_emails(): void
    {
        User::factory()->create([
            'email' => 'legacy-known@example.com',
            'role_id' => $this->roleId('student'),
        ]);

        $known = $this->postJson('/api/forgot-password', ['email' => 'legacy-known@example.com']);
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'legacy-ghost@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame(
            $known->json('message'),
            $unknown->json('message'),
            'Legacy endpoint must match the v1 anti-enumeration contract'
        );
    }
}
