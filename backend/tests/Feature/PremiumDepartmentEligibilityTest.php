<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Department Premium eligibility rule.
 *
 * Premium may only be sold (and premium-gated content only used) in a
 * department whose pool of AVAILABLE questions — published, not deleted,
 * assigned to the department — has reached the configured threshold
 * (services.premium.min_questions, default 400). The count and the
 * threshold are ALWAYS computed (DB + config); nothing is hardcoded.
 *
 * Rule 5 guard: the rule must never move free questions behind Premium —
 * free content stays open in ineligible departments.
 */
class PremiumDepartmentEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated test DB. Fixtures
        // are transaction-isolated and rolled back on teardown.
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
        } catch (QueryException $e) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL: ' . $e->getMessage());
        } catch (\BadMethodCallException $e) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL: ' . $e->getMessage());
        }
    }

    private const EXACT_MESSAGE =
        'Premium is not available yet for this department. We are adding more questions and study materials. Premium will become available when this department reaches 400 questions.';

    private int $deptId;
    private int $otherDeptId;
    private int $catId;
    private int $creatorId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Eligibility Cat', 'slug' => 'eligibility-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'Eligibility College', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->deptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Eligibility Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherDeptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Other Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->creatorId = (int) DB::table('users')->insertGetId([
            'name' => 'Creator', 'email' => 'eligibility-' . uniqid() . '@test.local',
            'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function makeExam(string $audience = 'public', ?int $deptId = null, bool $premiumFlag = false): int
    {
        return (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Eligibility Exam ' . uniqid(),
            'category_id' => $this->catId,
            'department_id' => $deptId ?? $this->deptId,
            'total_time' => 60, 'passing_percentage' => 50,
            'is_active' => 1,
            'is_premium' => $premiumFlag ? 1 : 0,
            'audience' => $audience,
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeQuestion(bool $approved = true): int
    {
        return (int) DB::table('questions')->insertGetId([
            'question_text' => 'Question ' . uniqid(), 'question_type' => 'multiple_choice',
            'answer' => 'A', 'points' => 1,
            'approved' => $approved ? 1 : 0,
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function linkPivot(int $examId, int $questionId): void
    {
        DB::table('exam_questions')->insert([
            'exam_id' => $examId, 'question_id' => $questionId,
            'order_number' => 1, 'points' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function student(array $overrides = []): User
    {
        return User::factory()->create($overrides + ['department_id' => $this->deptId]);
    }

    private function premiumStudent(array $overrides = []): User
    {
        $user = $this->student($overrides);
        $plan = Plan::create(['name' => 'Premium ' . uniqid(), 'price' => '200.00', 'duration_days' => 365, 'is_active' => true]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'start_date' => now()->subDays(10),
            'end_date' => now()->addMonths(11),
            'status' => 'active',
            'source' => 'admin',
        ]);

        return $user;
    }

    private function eligibilityJson(int $deptId): array
    {
        $payload = json_decode($this->getJson("/api/v1/departments/{$deptId}/premium-eligibility")->getContent(), true);

        return $payload['data'] ?? [];
    }

    /* ── 1. Count rule (published + not deleted + assigned) ───── */

    public function test_eligibility_endpoint_counts_only_available_questions(): void
    {
        $exam = $this->makeExam('public');
        $otherExam = $this->makeExam('public', $this->otherDeptId);

        $published = $this->makeQuestion(true);
        $this->linkPivot($exam, $published);

        $draft = $this->makeQuestion(false);            // draft — never counted
        $this->linkPivot($exam, $draft);

        $deleted = $this->makeQuestion(true);           // soft-deleted — never counted
        $this->linkPivot($exam, $deleted);
        DB::table('questions')->where('id', $deleted)->update(['deleted_at' => now()]);

        $otherDept = $this->makeQuestion(true);         // assigned elsewhere
        $this->linkPivot($otherExam, $otherDept);

        $this->makeQuestion(true);                      // assigned nowhere

        $curriculum = (int) DB::table('topics')->insertGetId([
            'topic_name' => 'Eligibility Topic ' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // curriculum-chain question: topic → chapter → course → department
        $courseId = (int) DB::table('courses')->insertGetId([
            'code' => 'ELG' . substr(uniqid(), -6), 'name' => 'Eligibility Course ' . uniqid(),
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $chapterId = (int) DB::table('chapters')->insertGetId([
            'course_id' => $courseId, 'name' => 'Eligibility Chapter ' . uniqid(),
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('topics')->where('id', $curriculum)->update(['chapter_id' => $chapterId]);
        DB::table('course_department')->insert([
            'course_id' => $courseId, 'department_id' => $this->deptId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('questions')->insert([
            'question_text' => 'Curriculum Question ' . uniqid(),
            'question_type' => 'multiple_choice', 'answer' => 'A', 'points' => 1,
            'topic_id' => $curriculum, 'approved' => 1,
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->eligibilityJson($this->deptId);

        // {published via exam, curriculum-only published} = 2
        $this->assertSame(2, (int) $data['available_questions'], 'draft/deleted/misassigned/orphan questions must not count');
        $this->assertSame(400, (int) $data['min_questions'], 'threshold must come from config (default 400)');
        $this->assertFalse((bool) $data['eligible'], 'two questions is far below the threshold');
        $this->assertSame(self::EXACT_MESSAGE, $data['message']);
    }

    /* ── 2. Threshold crossing is dynamic (config, not hardcoded) ─ */

    public function test_eligibility_flips_when_threshold_is_reached(): void
    {
        $exam = $this->makeExam('public');
        $q = $this->makeQuestion(true);
        $this->linkPivot($exam, $q);

        config(['services.premium.min_questions' => 2]);
        $below = $this->eligibilityJson($this->deptId);
        $this->assertSame(1, (int) $below['available_questions']);
        $this->assertFalse((bool) $below['eligible']);

        config(['services.premium.min_questions' => 1]);
        $reached = $this->eligibilityJson($this->deptId);
        $this->assertTrue((bool) $reached['eligible'], 'reaching the threshold must unlock Premium');
        $this->assertNull($reached['message'] ?? null);
    }

    /* ── 3. Backend purchase gate ─────────────────────────────── */

    public function test_payment_initiate_is_rejected_for_ineligible_department(): void
    {
        $plan = Plan::create(['name' => 'Premium ' . uniqid(), 'price' => '200.00', 'duration_days' => 30, 'is_active' => true]);
        $student = $this->student();

        $response = $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/payments/initiate', ['plan_id' => $plan->id]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'PREMIUM_NOT_AVAILABLE')
            ->assertJsonPath('message', self::EXACT_MESSAGE);

        $this->assertDatabaseMissing('subscription_payments', ['user_id' => $student->id]);
    }

    public function test_payment_initiate_is_allowed_once_threshold_is_reached(): void
    {
        config(['services.premium.min_questions' => 1]);
        $exam = $this->makeExam('public');
        $this->linkPivot($exam, $this->makeQuestion(true));

        $plan = Plan::create(['name' => 'Premium ' . uniqid(), 'price' => '200.00', 'duration_days' => 30, 'is_active' => true]);
        $student = $this->student();

        $response = $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/payments/initiate', ['plan_id' => $plan->id]);

        $this->assertFalse(
            $response->status() === 422 && $response->json('error_code') === 'PREMIUM_NOT_AVAILABLE',
            'an eligible department must never hit the eligibility gate: ' . $response->getContent()
        );
        $this->assertDatabaseHas('subscription_payments', ['user_id' => $student->id]);
    }

    /* ── 4. Backend premium-ACCESS gate ───────────────────────── */

    public function test_free_student_in_ineligible_department_can_open_premium_exam(): void
    {
        // Spec §4 (department below the question threshold): NO Premium
        // requirement, no forced subscription, no misleading Premium block —
        // the exam must open normally for a free student.
        $exam = $this->makeExam('premium');
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk();
    }

    public function test_premium_student_in_ineligible_department_can_open_premium_exam(): void
    {
        // Spec §4 — a subscriber is never worse off than a free classmate:
        // below the threshold the Premium exam simply opens for them too.
        $exam = $this->makeExam('premium');
        $premium = $this->premiumStudent();

        $this->actingAs($premium, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk();
    }

    public function test_premium_student_in_eligible_department_can_open_premium_exam(): void
    {
        config(['services.premium.min_questions' => 0]);
        $exam = $this->makeExam('premium');
        $premium = $this->premiumStudent();

        $this->actingAs($premium, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk();
    }

    public function test_student_without_department_keeps_the_old_entitlement_error(): void
    {
        // Regression guard: dept-less users are owned by the DEPARTMENT_REQUIRED
        // rule — the eligibility denial must not change their responses.
        $exam = $this->makeExam('premium');
        $free = User::factory()->create(['department_id' => null]);

        $this->actingAs($free, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'INSUFFICIENT_ENTITLEMENT');
    }

    /* ── 5. Free questions must stay FREE (rule 5) ────────────── */

    public function test_free_questions_remain_accessible_in_ineligible_department(): void
    {
        $exam = $this->makeExam('public');
        $this->linkPivot($exam, $this->makeQuestion(true));
        $student = $this->student(); // department far below the threshold

        $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$exam}/questions")
            ->assertOk();
    }

    /* ── 6. Legacy purchase surface uses the same rule ────────── */

    public function test_legacy_payment_initiate_is_rejected_for_ineligible_department(): void
    {
        $plan = Plan::create(['name' => 'Premium ' . uniqid(), 'price' => '200.00', 'duration_days' => 30, 'is_active' => true]);
        $student = $this->student();

        $response = $this->actingAs($student, 'sanctum')
            ->postJson('/api/payments/initiate', ['plan_id' => $plan->id]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'PREMIUM_NOT_AVAILABLE')
            ->assertJsonPath('message', self::EXACT_MESSAGE);
    }
}
