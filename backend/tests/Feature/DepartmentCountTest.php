<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression suite for the /admin/departments CMS columns: the departments
 * index/show endpoints must report exams_count (non-deleted exams) and
 * questions_count (DISTINCT questions across those exams' exam_questions
 * pivot) so the CMS numbers reconcile with the student-facing exam listing.
 */
class DepartmentCountTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path shared with BiDashboardAnalyticsTest: BI_SKIP_MIGRATE=1
        // trusts the pre-migrated shared DB and wraps each test in a
        // transaction that is rolled back on teardown.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        parent::refreshDatabase();
    }

    private int $deptId;
    private int $catId;
    private int $creatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->creatorId = (int) DB::table('users')->insertGetId([
            'name' => 'Creator', 'email' => 'deptcount-' . uniqid() . '@test.local',
            'password' => bcrypt('secret'), 'role_id' => $this->roleId('admin'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Dept Count Cat', 'slug' => 'dept-count-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'Dept Count College', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->deptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Dept Count Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    private function makeExam(string $title): int
    {
        return (int) DB::table('exams')->insertGetId([
            'exam_title' => $title, 'category_id' => $this->catId,
            'department_id' => $this->deptId,
            'total_time' => 60, 'passing_percentage' => 50,
            'is_active' => 1, 'audience' => 'public',
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeQuestion(string $text): int
    {
        return (int) DB::table('questions')->insertGetId([
            'question_text' => $text, 'question_type' => 'multiple_choice',
            'answer' => 'A', 'points' => 1, 'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function linkPivot(int $examId, int $questionId, int $order): void
    {
        DB::table('exam_questions')->insert([
            'exam_id' => $examId, 'question_id' => $questionId,
            'order_number' => $order, 'points' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function deptRowFromIndex(int $deptId): ?array
    {
        $payload = json_decode($this->getJson('/api/v1/departments')->getContent(), true);
        return collect($payload['data'] ?? [])->firstWhere('id', $deptId);
    }

    public function test_department_questions_count_matches_pivot_not_question_bank(): void
    {
        $examA = $this->makeExam('Count Exam A');
        $examB = $this->makeExam('Count Exam B');

        $q1 = $this->makeQuestion('Q1');
        $q2 = $this->makeQuestion('Q2');
        $q3 = $this->makeQuestion('Q3');
        $orphan = $this->makeQuestion('Orphan - in no exam');

        $this->linkPivot($examA, $q1, 1);
        $this->linkPivot($examA, $q2, 2);
        // q1 appears in BOTH exams: DISTINCT must count it once per department
        $this->linkPivot($examB, $q3, 1);
        $this->linkPivot($examB, $q1, 2); // shared with exam A (a within-exam duplicate is impossible: exam_questions has a unique (exam_id, question_id) index)

        $row = $this->deptRowFromIndex($this->deptId);
        $this->assertNotNull($row);
        // Distinct questions {q1,q2,q3} = 3 — not 5 links, and the orphan is excluded
        $this->assertSame(3, (int) $row['questions_count']);
        $this->assertSame(2, (int) $row['exams_count']);
    }

    public function test_soft_deleted_exams_are_excluded_from_both_counts(): void
    {
        $examA = $this->makeExam('Kept Exam');
        $examB = $this->makeExam('Doomed Exam');
        $q1 = $this->makeQuestion('Q1');
        $q2 = $this->makeQuestion('Q2');
        $this->linkPivot($examA, $q1, 1);
        $this->linkPivot($examB, $q2, 1);

        DB::table('exams')->where('id', $examB)->update(['deleted_at' => now()]);

        $row = $this->deptRowFromIndex($this->deptId);
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row['exams_count']);
        $this->assertSame(1, (int) $row['questions_count']);
    }

    public function test_department_with_no_exams_reports_zero_counts(): void
    {
        $row = $this->deptRowFromIndex($this->deptId);
        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row['questions_count']);
        $this->assertSame(0, (int) $row['exams_count']);
    }

    public function test_show_endpoint_reports_the_same_counts(): void
    {
        $exam = $this->makeExam('Show Exam');
        $q1 = $this->makeQuestion('Q1');
        $q2 = $this->makeQuestion('Q2');
        $this->linkPivot($exam, $q1, 1);
        $this->linkPivot($exam, $q2, 2);

        $payload = json_decode($this->getJson('/api/v1/departments/' . $this->deptId)->getContent(), true);
        $data = $payload['data'] ?? $payload;
        $this->assertSame(2, (int) ($data['questions_count'] ?? -1));
        $this->assertSame(1, (int) ($data['exams_count'] ?? -1));
    }
}
