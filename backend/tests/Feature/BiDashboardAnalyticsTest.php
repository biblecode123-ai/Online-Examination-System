<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 2 BI analytics: windowed participation/performance endpoints
 * (exam-analytics, category-analytics, mode-analytics, retakes).
 *
 * Uses RefreshDatabase (real migrations). Some migrations use MySQL-specific
 * DDL, so on SQLite the suite skips cleanly instead of erroring (same design
 * as ExamContentProtectionTest; CI runs it against MySQL).
 */
class BiDashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated BI_TEST_DB. Fixtures
        // are still transaction-isolated and cleaned up in tearDown(). CI and
        // normal runs never set this and take the standard RefreshDatabase path.
        if (env('BI_SKIP_MIGRATE')) {
            // Wrap each test in a transaction and roll it back on teardown,
            // so the pre-migrated shared database stays pristine (same
            // mechanics as the DatabaseTransactions trait).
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
            $this->markTestSkipped(
                'Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL'
            );
        } catch (\BadMethodCallException) {
            $this->markTestSkipped(
                'SQLite cannot drop foreign keys during migrations — requires MySQL'
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        Cache::flush();
    }

    /* ── helpers ─────────────────────────────────────────────── */

    private function adminUser(): User
    {
        $roleId = (int) DB::table('roles')->where('slug', 'admin')->value('id');
        return User::factory()->create(['role_id' => $roleId]);
    }

    private function studentUser(): User
    {
        $roleId = (int) DB::table('roles')->where('slug', 'student')->value('id');
        return User::factory()->create(['role_id' => $roleId]);
    }

    private function makeExam(string $title, int $passMark): int
    {
        return (int) DB::table('exams')->insertGetId([
            'exam_title' => $title,
            'category_id' => $this->categoryId(),
            'passing_percentage' => $passMark,
            'total_time' => 60,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $this->creatorId(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attempt(int $userId, int $examId, array $attrs = []): void
    {
        DB::table('exam_attempts')->insert(array_merge([
            'user_id' => $userId,
            'exam_id' => $examId,
            'mode' => 'test',
            'status' => 'completed',
            'start_time' => now(),
            'end_time' => now()->addHour(),
            'points' => 0,
            'current_question_index' => 0,
            'extra_time_used' => 0,
            'time_expired' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));
    }

    private ?int $catId = null;

    private ?int $creator = null;

    private function creatorId(): int
    {
        if ($this->creator === null) {
            $this->creator = $this->adminUser()->id;
        }
        return $this->creator;
    }

    private function categoryId(): int
    {
        if ($this->catId === null) {
            $this->catId = (int) DB::table('exam_categories')->insertGetId([
                'name' => 'BI Test Category',
                'slug' => 'bi-test-category',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        return $this->catId;
    }

    /** Fixture: exam X (pass 50) + exam Y (pass 70), 9 attempts, hand-computed metrics. */
    private function seedFixture(): array
    {
        $x = $this->makeExam('BI Test Exam X', 50);
        $y = $this->makeExam('BI Test Exam Y', 70);
        $u1 = $this->studentUser();
        $u2 = $this->studentUser();

        $old = now()->subDays(100)->toDateTimeString();
        $d10 = now()->subDays(10)->toDateTimeString();
        $d5 = now()->subDays(5)->toDateTimeString();
        $now = now()->toDateTimeString();
        $yest = now()->subDay()->toDateTimeString();

        // [user, exam, mode, status, score, created_at]
        $rows = [
            [$u1->id, $x, 'test', 'completed', 80, $d10],
            [$u1->id, $x, 'test', 'completed', 30, $d5],
            [$u1->id, $x, 'test', 'completed', 90, $old], // makes u1 "returning" in recent windows
            [$u1->id, $y, 'gaming', 'in_progress', null, $now],
            [$u2->id, $x, 'study', 'completed', 60, $now],
            [$u2->id, $y, 'real_exam', 'completed', 75, $yest],
            [$u2->id, $y, 'real_exam', 'completed', 65, $yest],
            [$u2->id, $y, 'real_exam', 'completed', 80, $now],
            [$u2->id, $y, 'real_exam', 'started', null, $now],
        ];
        foreach ($rows as [$uid, $eid, $mode, $status, $score, $ts]) {
            $this->attempt($uid, $eid, ['mode' => $mode, 'status' => $status, 'score' => $score, 'created_at' => $ts, 'updated_at' => $ts]);
        }

        return compact('x', 'y', 'u1', 'u2');
    }

    private function biGet(User $admin, string $uri, array $query = [])
    {
        return $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/bi/dashboard/' . $uri . (count($query) ? '?' . http_build_query($query) : ''));
    }

    /* ── tests ───────────────────────────────────────────────── */

    /** @test */
    public function exam_analytics_computes_per_exam_metrics_with_per_exam_pass_marks()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'exam-analytics', ['limit' => 100]);
        $res->assertOk()->assertJson(['success' => true]);

        $rows = collect($res->json('data'))->keyBy('key');
        $x = $rows->get('');
        $this->assertNotNull($rows->firstWhere('exam_title', 'BI Test Exam X'));
        $this->assertNotNull($rows->firstWhere('exam_title', 'BI Test Exam Y'));

        $x = $rows->firstWhere('exam_title', 'BI Test Exam X');
        $y = $rows->firstWhere('exam_title', 'BI Test Exam Y');

        // Exam X: 4 attempts, 4 completed, 2 unique, pass mark 50 → 3 passes, 1 fail (30)
        $this->assertEquals(4, $x['total_attempts']);
        $this->assertEquals(4, $x['completed_attempts']);
        $this->assertEquals(2, $x['unique_students']);
        $this->assertEquals(3, $x['passes']);
        $this->assertEquals(1, $x['fails']);
        $this->assertEquals(75.0, $x['pass_rate']);
        $this->assertEquals(65.0, $x['average_score']); // (80+30+60)/3 — one at pass 50
        $this->assertEquals(1, $x['is_active']);

        // Exam Y: 5 attempts, 3 completed, 2 unique, pass mark 70 → 2 passes, 1 fail (65)
        $this->assertEquals(5, $y['total_attempts']);
        $this->assertEquals(3, $y['completed_attempts']);
        $this->assertEquals(2, $y['unique_students']);
        $this->assertEquals(2, $y['passes']);
        $this->assertEquals(1, $y['fails']);
        $this->assertEquals(66.7, $y['pass_rate']);
        $this->assertEquals(73.3, $y['average_score']); // (75+65+80)/3
    }

    /** @test */
    public function date_window_filters_attempts_by_created_at()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();
        $res = $this->biGet($admin, 'exam-analytics', ['date_from' => $from, 'date_to' => $to, 'limit' => 100]);
        $res->assertOk();

        $rows = collect($res->json('data'));
        $x = $rows->firstWhere('exam_title', 'BI Test Exam X');
        $this->assertNotNull($x);
        // Window excludes the 100-day-old and 10-day-old attempts
        $this->assertEquals(2, $x['total_attempts']);
        $this->assertEquals(1, $x['passes']);
        $this->assertEquals(50.0, $x['pass_rate']);

        // Cache keys must differ per window (no stale cross-window leakage)
        $this->biGet($admin, 'exam-analytics', ['limit' => 100])->assertOk();
        $res2 = $this->biGet($admin, 'exam-analytics', ['date_from' => $from, 'date_to' => $to, 'limit' => 100])->assertOk();
        $this->assertEquals(2, collect($res2->json('data'))->firstWhere('exam_title', 'BI Test Exam X')['total_attempts']);
    }

    /** @test */
    public function mode_analytics_groups_by_actual_attempt_mode_values()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'mode-analytics');
        $res->assertOk()->assertJson(['success' => true]);

        $modes = collect($res->json('data'))->keyBy('key');
        $this->assertEquals(3, $modes['test']['total_attempts']);
        $this->assertEquals(4, $modes['real_exam']['total_attempts']);
        $this->assertEquals(2, $modes['real_exam']['passes']);
        $this->assertEquals(1, $modes['study']['passes']);
        $this->assertEquals(0, $modes['gaming']['completed_attempts']);
    }

    /** @test */
    public function retakes_reports_buckets_and_first_time_vs_returning()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        // All time: u1-X has 3 attempts; u2-Y has 4; the rest are singles
        $res = $this->biGet($admin, 'retakes')->assertOk();
        $data = $res->json('data');
        $this->assertEquals(['1' => 2, '2' => 0, '3' => 1, '4+' => 1], $data['attempts_per_user_exam']);
        $this->assertEquals(4, $data['total_user_exam_pairs']);
        $this->assertEquals(2, $data['first_time_participants']);
        $this->assertEquals(0, $data['returning_participants']); // no window → undefined

        // 7-day window: excludes the 100-day-old and 10-day-old attempts
        $res2 = $this->biGet($admin, 'retakes', [
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ])->assertOk();
        $w = $res2->json('data');
        $this->assertEquals(['1' => 3, '2' => 0, '3' => 0, '4+' => 1], $w['attempts_per_user_exam']);
        $this->assertEquals(1, $w['first_time_participants']);  // u2
        $this->assertEquals(1, $w['returning_participants']);   // u1 (first-ever = 100d ago)
    }

    /** @test */
    public function category_analytics_aggregates_by_exam_category()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'category-analytics')->assertOk();
        $rows = collect($res->json('data'))->keyBy('key');
        $cat = $rows->get((string) $this->catId) ?? $rows->get($this->catId);
        $this->assertNotNull($cat, 'fixture category row missing');
        $this->assertEquals(9, $cat['total_attempts']);
        $this->assertEquals(5, $cat['passes']);
        $this->assertEquals(2, $cat['fails']);
        $this->assertEquals(71.4, $cat['pass_rate']);
    }

    /** @test */
    public function analytics_endpoints_require_admin_role()
    {
        $this->seedFixture();

        // Guest → 401
        $this->getJson('/api/v1/admin/bi/dashboard/exam-analytics')->assertStatus(401);

        // Student → 403
        $student = $this->studentUser();
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/bi/dashboard/exam-analytics')->assertStatus(403);
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/bi/dashboard/retakes')->assertStatus(403);
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/bi/dashboard/mode-analytics')->assertStatus(403);
    }


    /* ── Phase 2 completion: previously-missing endpoints ────── */

    private function departmentId(): int
    {
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'BI Test College',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('departments')->insertGetId([
            'name' => 'BI Test Department',
            'college_id' => $collegeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @test */
    public function top_exams_top_categories_and_top_departments_endpoints_work()
    {
        $this->seedFixture();
        $deptId = $this->departmentId();
        $admin = $this->adminUser();

        foreach (['top-exams' => 'total_attempts', 'top-categories' => 'total_attempts'] as $uri => $sortField) {
            $res = $this->biGet($admin, $uri);
            $res->assertOk()->assertJson(['success' => true]);
            $rows = $res->json('data');
            $this->assertIsArray($rows);
            $this->assertNotEmpty($rows, "$uri should return rows after seeding");
        }

        $topExams = $this->biGet($admin, 'top-exams')->json('data');
        $x = collect($topExams)->firstWhere('exam_title', 'BI Test Exam X');
        $this->assertNotNull($x, 'exam X present in top-exams');
        $this->assertEquals(4, $x['total_attempts']);
        $this->assertArrayHasKey('category_name', $x);
        $this->assertArrayHasKey('is_active', $x);

        $topCats = $this->biGet($admin, 'top-categories')->json('data');
        $cat = $topCats[0] ?? null;
        $this->assertNotNull($cat);
        $this->assertEquals(9, $cat['total_attempts']);
        $this->assertEquals(2, $cat['unique_students']);
        $this->assertArrayHasKey('total_exams', $cat);
    }

    /** @test */
    public function top_departments_reports_attempts_and_student_stats()
    {
        $this->seedFixture();
        $deptId = $this->departmentId();
        DB::table('exams')->whereIn('id', [DB::table('exams')->where('exam_title', 'BI Test Exam X')->value('id'), DB::table('exams')->where('exam_title', 'BI Test Exam Y')->value('id')])->update(['department_id' => $deptId]);
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'top-departments');
        $res->assertOk()->assertJson(['success' => true]);
        $rows = $res->json('data');
        $dept = collect($rows)->firstWhere('department', 'BI Test Department');
        $this->assertNotNull($dept, 'department appears in top-departments');
        $this->assertEquals(9, $dept['total_attempts']);
        $this->assertArrayHasKey('total_students', $dept);
        $this->assertArrayHasKey('active_users', $dept);
        $this->assertArrayHasKey('premium_users', $dept);
    }

    /** @test */
    public function department_analytics_supports_window_and_pass_fail_semantics()
    {
        $this->seedFixture();
        $deptId = $this->departmentId();
        DB::table('exams')->whereIn('id', [DB::table('exams')->where('exam_title', 'BI Test Exam X')->value('id'), DB::table('exams')->where('exam_title', 'BI Test Exam Y')->value('id')])->update(['department_id' => $deptId]);
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'department-analytics', ['limit' => 100]);
        $res->assertOk()->assertJson(['success' => true]);

        $dept = collect($res->json('data'))->firstWhere('department_name', 'BI Test Department');
        $this->assertNotNull($dept);
        $this->assertEquals(9, $dept['total_attempts']);
        $this->assertEquals(2, $dept['unique_students']);
        $this->assertEquals(7, $dept['completed_attempts']);
        $this->assertEquals(5, $dept['passes']);
        $this->assertEquals(2, $dept['fails']);
        $this->assertEquals(71.4, $dept['pass_rate']);

        // Window excluding the 100-day-old attempt: 8 attempts, u1 first-ever inside window
        $res2 = $this->biGet($admin, 'department-analytics', ['date_from' => now()->subDays(30)->toDateString()]);
        $dept2 = collect($res2->json('data'))->firstWhere('department_name', 'BI Test Department');
        $this->assertEquals(8, $dept2['total_attempts']);
    }

    /** @test */
    public function all_endpoint_returns_all_metric_blocks_including_phase_2()
    {
        $this->seedFixture();
        $admin = $this->adminUser();

        $res = $this->biGet($admin, 'all');
        $res->assertOk()->assertJson(['success' => true]);

        $data = $res->json('data');
        foreach (['summary', 'top_exams', 'top_categories', 'top_departments', 'user_distribution', 'university_statistics', 'revenue', 'marketing', 'exam_analytics', 'category_analytics', 'department_analytics', 'mode_analytics', 'retakes'] as $key) {
            $this->assertArrayHasKey($key, $data, "/all response includes $key");
        }
        $this->assertNotEmpty($data['exam_analytics']);
        $this->assertNotEmpty($data['retakes']['attempts_per_user_exam'] ?? []);
    }

    /** @test */
    public function phase2_endpoints_reject_invalid_date_windows_with_422()
    {
        $admin = $this->adminUser();

        $this->biGet($admin, 'exam-analytics', ['date_from' => 'not-a-date'])->assertStatus(422);
        $this->biGet($admin, 'category-analytics', ['date_to' => '2035-01-01'])->assertStatus(422);
        $this->biGet($admin, 'retakes', ['limit' => 999])->assertStatus(422);
        $this->biGet($admin, 'mode-analytics', ['date_from' => '2026-05-01', 'date_to' => '2026-01-01'])->assertStatus(422);
        $this->biGet($admin, 'department-analytics', ['date_from' => 'garbage'])->assertStatus(422);
    }
}
