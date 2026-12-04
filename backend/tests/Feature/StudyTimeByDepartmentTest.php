<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Contract for GET /api/v1/admin/study/study-time
 * (StudyAdminController::studyTimeByDepartment).
 *
 * Behaviours under test:
 *  1. Auth + role gate
 *  2. Response shape
 *  3. Period parameter resolves date range
 *  4. Custom date_from / date_to override period
 *  5. Groups completed sessions by department
 *  6. Ignores incomplete sessions and zero-active-seconds
 */
class StudyTimeByDepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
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

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        $this->admin = User::factory()->create(['role_id' => $this->roleId('admin')]);
    }

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    /** Insert a reading_session with a linked department via study_materials. */
    private function seedSession(array $overrides = []): int
    {
        $deptId = $overrides['department_id']
            ?? (int) (DB::table('departments')->first()?->id ?? 1);
        $userId = $overrides['user_id'] ?? $this->admin->id;

        $materialId = (int) DB::table('study_materials')->insertGetId([
            'title' => 'Test Material ' . uniqid(),
            'type' => 'short_note',
            'file_path' => '/tmp/test.pdf',
            'department_id' => $deptId,
            'created_by' => $userId,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('reading_sessions')->insertGetId([
            'user_id' => $userId,
            'study_material_id' => $materialId,
            'status' => $overrides['status'] ?? 'completed',
            'started_at' => $overrides['started_at'] ?? now()->subHours(2),
            'active_seconds' => $overrides['active_seconds'] ?? 300,
            'progress_percent' => $overrides['progress_percent'] ?? 90,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /* ── 1. Auth + role gate ────────────────────────────────── */

    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/v1/admin/study/study-time')
            ->assertStatus(401);
    }

    public function test_student_role_returns_403(): void
    {
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertStatus(403);
    }

    public function test_admin_can_access(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    /* ── 2. Response shape ──────────────────────────────────── */

    public function test_response_has_expected_shape(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'departments',
                    'totals' => [
                        'total_active_seconds',
                        'total_sessions',
                        'total_notes_completed',
                        'avg_session_seconds',
                        'departments_with_activity',
                    ],
                    'period' => ['from', 'to'],
                ],
            ]);
    }

    public function test_empty_database_returns_zero_totals(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk()
            ->assertPath('data.totals.total_sessions', 0)
            ->assertPath('data.totals.total_active_seconds', 0)
            ->assertPath('data.totals.departments_with_activity', 0);
    }

    /* ── 3. Period parameter ────────────────────────────────── */

    /** @dataProvider periodProvider */
    public function test_period_resolves_correct_date_range(string $period, string $expectedFrom): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/study/study-time?period={$period}")
            ->assertOk()
            ->assertPath('data.period.from', $expectedFrom);
    }

    public static function periodProvider(): array
    {
        $now = now();
        return [
            'today'      => ['today', $now->toDateString()],
            'this_month' => ['this_month', $now->startOfMonth()->toDateString()],
            'last_month' => ['last_month', $now->copy()->subMonth()->startOfMonth()->toDateString()],
            'this_year'  => ['this_year', $now->startOfYear()->toDateString()],
        ];
    }

    public function test_custom_date_from_to_override_period(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time?period=this_month&date_from=2025-01-01&date_to=2025-06-30')
            ->assertOk()
            ->assertPath('data.period.from', '2025-01-01')
            ->assertPath('data.period.to', '2025-06-30');
    }

    /* ── 4. Grouping by department ───────────────────────────── */

    public function test_groups_sessions_by_department(): void
    {
        $deptId = (int) DB::table('departments')->first()?->id;
        if (!$deptId) {
            $deptId = (int) DB::table('departments')->insertGetId([
                'name' => 'Test Dept', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->seedSession(['active_seconds' => 100, 'department_id' => $deptId]);
        $this->seedSession(['active_seconds' => 200, 'department_id' => $deptId]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk();

        $depts = $response->json('data.departments');
        $this->assertNotEmpty($depts);

        $first = collect($depts)->firstWhere('dept_id', $deptId);
        $this->assertNotNull($first);
        $this->assertEquals(300, $first['total_active_seconds']);
        $this->assertEquals(2, $first['session_count']);
    }

    /* ── 5. Filters incomplete / zero-seconds sessions ──────── */

    public function test_ignores_incomplete_sessions(): void
    {
        $this->seedSession(['status' => 'active']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk()
            ->assertPath('data.totals.total_sessions', 0);
    }

    public function test_ignores_zero_active_seconds(): void
    {
        $this->seedSession(['active_seconds' => 0]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/study/study-time')
            ->assertOk()
            ->assertPath('data.totals.total_sessions', 0);
    }
}
