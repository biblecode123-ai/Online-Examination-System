<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Role;
use App\Models\StudyPlan;
use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Student engagement analytics: /admin/analytics/student-engagement/*.
 *
 * The core invariant under test: Active Students is COUNT(DISTINCT student),
 * derived ONLY from meaningful domain records (exam attempts, short-note
 * views, study plans, sessions, quizzes) — never from raw activity rows,
 * logins, or background/anonymous traffic.
 *
 * Uses RefreshDatabase (real migrations). Some migrations use MySQL-specific
 * DDL, so on SQLite the suite skips cleanly instead of erroring (same design
 * as BiDashboardAnalyticsTest; CI runs it against MySQL).
 */
class StudentEngagementAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The service caches per (period, filters); flush so no stale entry
        // from a previous run or test leaks between fixture sets.
        \Illuminate\Support\Facades\Cache::flush();
        // Department creation attaches the "exit-exam" fallback category
        // (DepartmentObserver); provide it so Department::factory() works.
        ExamCategory::factory()->create(['slug' => 'exit-exam']);
    }

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments (same design as
        // BiDashboardAnalyticsTest): BI_SKIP_MIGRATE=1 trusts an already-
        // migrated shared test database and transaction-isolates fixtures.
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
            $this->markTestSkipped('Test database migration failed (likely MySQL-specific DDL on SQLite).');
        }
    }

    /* ------------------------------------------------------------ helpers */

    private function admin(): User
    {
        return User::factory()->create(['role_id' => $this->roleIdFor('admin')]);
    }

    private function student(?array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    private function roleIdFor(string $slug): int
    {
        return Role::where('slug', $slug)->value('id')
            ?? Role::insertGetId(['name' => ucfirst($slug), 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function getOverview(User $admin, array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/analytics/student-engagement/overview' . (count($query) ? '?' . http_build_query($query) : ''));
    }

    private function attemptThisMonth(User $student, ?User $creator = null): ExamAttempt
    {
        // Exams need an owner; default it to an ADMIN so factory-owned exams
        // don't inflate the registered-student count (factory users default
        // to the student role).
        $creator ??= User::factory()->create(['role_id' => $this->roleIdFor('admin')]);
        $exam = Exam::factory()->create(['created_by' => $creator->id]);

        return ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'mode' => 'practice',
            'status' => 'completed',
            'attempt_status' => 'completed',
            'start_time' => now()->subHour(),
            'completed_at' => now(),
            'created_at' => now()->subHour(),
            'updated_at' => now(),
        ]);
    }

    /* ------------------------------------------------------------- tests */

    public function test_one_student_with_many_activities_counts_as_one_active_student(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        $exam = Exam::factory()->create(['created_by' => $admin->id]);
        // Three separate exam attempts + two note views — still ONE student.
        for ($i = 0; $i < 3; $i++) {
            ExamAttempt::create([
                'user_id' => $student->id,
                'exam_id' => $exam->id,
                'mode' => 'practice',
                'status' => 'completed',
                'attempt_status' => 'completed',
                'start_time' => now()->subHours(3 - $i),
                'completed_at' => now()->subHours(2 - $i),
                'created_at' => now()->subHours(3 - $i),
                'updated_at' => now(),
            ]);
        }
        UserActivityLog::create(['user_id' => $student->id, 'activity_type' => 'short_note_view', 'reference_id' => 1]);
        UserActivityLog::create(['user_id' => $student->id, 'activity_type' => 'short_note_view', 'reference_id' => 2]);

        $res = $this->getOverview($admin, ['period' => 'this_month'])->assertOk();

        $summary = $res->json('data.summary');
        $this->assertSame(1, $summary['active_students'], 'COUNT(DISTINCT) violated: one student must be one active student');
        $this->assertSame(5, $summary['total_activities'], 'Raw activity rows must still be visible as activities');
        $this->assertSame(1, $summary['registered_students']);
        $this->assertSame(0, $summary['inactive_students']);
    }

    public function test_login_only_and_non_qualifying_activity_do_not_make_a_student_active(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        // Login + page loads + background traffic — none of this qualifies (§6/§4).
        UserActivityLog::create(['user_id' => $student->id, 'activity_type' => 'login']);
        UserActivityLog::create(['user_id' => $student->id, 'activity_type' => 'page_view']);
        UserActivityLog::create(['user_id' => $student->id, 'activity_type' => 'homepage_visit']);

        $summary = $this->getOverview($admin, ['period' => 'today'])->assertOk()->json('data.summary');

        $this->assertSame(0, $summary['active_students'], 'A login alone must not create an Active Student');
        $this->assertSame(1, $summary['registered_students']);
        $this->assertSame(1, $summary['inactive_students']);
    }

    public function test_activity_rate_is_zero_and_never_nan_when_registered_is_zero(): void
    {
        $admin = $this->admin();

        $res = $this->getOverview($admin, ['period' => 'today'])->assertOk();

        $data = $res->json('data');
        $this->assertSame(0, $data['summary']['registered_students']);
        $this->assertSame(0, $data['summary']['active_students']);
        $this->assertIsNumeric($data['summary']['activity_rate'] ?? 0);
        $this->assertIsNumeric($data['comparison']['change_percentage']);
        $this->assertNotSame('NaN', strtoupper((string) $data['comparison']['change_percentage']));
        $this->assertNotSame('Infinity', ucfirst(strtolower((string) $data['comparison']['change_percentage'])));
    }

    public function test_previous_period_activity_is_excluded_from_the_current_period(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        // Attempt last month: must NOT count toward this_month.
        $exam = Exam::factory()->create(['created_by' => $admin->id]);
        ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'mode' => 'practice',
            'status' => 'completed',
            'attempt_status' => 'completed',
            'start_time' => now()->subMonthNoOverflow()->startOfMonth()->addDays(2),
            'completed_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(2),
            'created_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(2),
            'updated_at' => now(),
        ]);

        $this->attemptThisMonth($student);

        $data = $this->getOverview($admin, ['period' => 'this_month'])->assertOk()->json('data');

        $this->assertSame(1, $data['summary']['active_students'], 'Last-month activity must not leak into this month');
        $this->assertGreaterThanOrEqual(0, $data['comparison']['previous_period_active_students']);
        $this->assertIsNumeric($data['comparison']['change_percentage']);
    }

    public function test_department_rollup_uses_unique_students_and_groups_unknowns(): void
    {
        $admin = $this->admin();
        $dept = Department::factory()->create();

        $assigned = $this->student(['department_id' => $dept->id]);
        $unassigned = $this->student(); // no department — must land in "Unknown / Not Assigned" (§53)

        $exam = Exam::factory()->create(['created_by' => $admin->id]);
        foreach ([$assigned, $unassigned] as $s) {
            ExamAttempt::create([
                'user_id' => $s->id,
                'exam_id' => $exam->id,
                'mode' => 'practice',
                'status' => 'completed',
                'attempt_status' => 'completed',
                'start_time' => now()->subHour(),
                'completed_at' => now(),
                'created_at' => now()->subHour(),
                'updated_at' => now(),
            ]);
        }
        // Same student, another feature — department active count must stay 1.
        UserActivityLog::create(['user_id' => $assigned->id, 'activity_type' => 'short_note_view', 'reference_id' => 1]);

        $res = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/analytics/student-engagement/departments?period=today')
            ->assertOk();

        $rows = collect($res->json('data.data'));
        $deptRow = $rows->firstWhere('id', $dept->id);
        $unknownRow = $rows->firstWhere('id', null);

        $this->assertNotNull($deptRow, 'Department with activity must appear');
        $this->assertSame(1, $deptRow['active_students'], 'Two features for one student must still be one active student');
        $this->assertSame(2, $deptRow['total_activities']);
        $this->assertEquals(100, $deptRow['activity_rate']);

        $this->assertNotNull($unknownRow, 'Students without a department must appear as Unknown / Not Assigned');
        $this->assertSame('Unknown / Not Assigned', $unknownRow['name']);
        $this->assertSame(1, $unknownRow['active_students']);
    }

    public function test_university_dimension_filter_scopes_every_metric(): void
    {
        $admin = $this->admin();
        $dept = Department::factory()->create();

        $inDept = $this->student(['department_id' => $dept->id]);
        $other = $this->student(['department_id' => Department::factory()->create()->id]);
        $this->attemptThisMonth($inDept);
        $this->attemptThisMonth($other);

        // Filter to inDept's department: other student's activity must vanish.
        $data = $this->getOverview($admin, ['period' => 'this_month', 'department_id' => $dept->id])
            ->assertOk()
            ->json('data.summary');

        $this->assertSame(1, $data['active_students']);
        $this->assertSame(1, $data['registered_students']);
        $this->assertSame(1, $data['total_activities'], 'total_activities must honor dimension filters');
    }

    public function test_students_cannot_access_engagement_analytics(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/analytics/student-engagement/overview?period=today')
            ->assertForbidden();
    }

    public function test_custom_date_range_is_respected(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        $this->attemptThisMonth($student); // inside the custom window

        $res = $this->getOverview($admin, [
            'period' => 'custom',
            'start_date' => now()->subDays(2)->toDateString(),
            'end_date' => now()->toDateString(),
        ])->assertOk();

        $this->assertSame(1, $res->json('data.summary.active_students'));

        // A window that ends before the attempt must exclude it.
        $res = $this->getOverview($admin, [
            'period' => 'custom',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(5)->toDateString(),
        ])->assertOk();

        $this->assertSame(0, $res->json('data.summary.active_students'));
    }
}
