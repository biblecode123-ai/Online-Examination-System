<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamMode;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PremiumEligibilityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Premium exam gate — SPEC CONTRACT (§4 Premium exams, §6 Backend Security).
 *
 * A Premium exam is PREVIEWABLE, not sealed. For a student of the exam's OWN
 * department:
 *
 *   | department questions | Premium | expected                           |
 *   | < threshold          | no      | full access, no Premium demanded   |
 *   | >= threshold         | no      | first 10 only, question 11+ locked |
 *   | >= threshold         | yes     | every question                     |
 *   | any                  | other   | 403 DEPARTMENT_MISMATCH, no attempt|
 *
 * Every number is computed at runtime — the department's available-question
 * count from the database, the threshold from `services.premium.min_questions`
 * (tests move that config to prove nothing is hardcoded).
 *
 * The gate must hold on ALL URL families the SPA (or a hand-made API call)
 * may use — this class sweeps exactly the endpoints of the original incident
 * (the SPA crashed with "Exam Error" because every one of them blanket-403'd;
 * under the spec they must SERVE the capped preview instead):
 *
 *   GET  /api/v1/exams/{id}                   metadata only → 200, no questions
 *   GET  /api/v1/exams/{id}/questions         first-10 preview (capped)
 *   GET  /api/v1/exams/public/{id}            metadata only → 200, no questions
 *   GET  /api/v1/exams/public/{id}/questions  first-10 preview (capped)
 *   POST /api/v1/student/exams/{id}/start     attempt CAPPED to the preview
 *   POST /api/v1/exams/public/{id}/start      attempt CAPPED to the preview
 *
 * Locked questions are never serialized at all, so `answer`, `is_correct`
 * and `explanation` cannot leak through any of them (spec §6).
 */
class PremiumExamGateTest extends TestCase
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

    private int $catId;
    private int $ownDeptId;
    private int $otherDeptId;
    private int $creatorId;

    protected function setUp(): void
    {
        parent::setUp();

        // The student start route resolves `mode` against the exam_modes
        // catalog BEFORE the access decision — without a matching row the
        // request 422s on "Unknown exam mode" instead of reaching the gate.
        foreach (['test', 'study'] as $mode) {
            ExamMode::firstOrCreate(['name' => $mode], ['description' => ucfirst($mode) . ' mode']);
        }
        Cache::flush();

        $this->catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Gate Test Category', 'slug' => 'gate-test-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'Gate Test College', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ownDeptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Gate Own Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherDeptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Gate Other Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->creatorId = (int) DB::table('users')->insertGetId([
            'name' => 'Gate Creator', 'email' => 'gate-' . uniqid() . '@test.local',
            'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    /** A Premium exam of the student's own department with $questionCount approved questions. */
    private function premiumExam(int $questionCount = 15): int
    {
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Gate Test Premium Exam ' . uniqid(),
            'category_id' => $this->catId,
            'department_id' => $this->ownDeptId,
            'total_time' => 60, 'passing_percentage' => 50,
            'is_active' => 1,
            'is_premium' => 1,
            'audience' => 'premium',
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        for ($i = 1; $i <= $questionCount; $i++) {
            $questionId = (int) DB::table('questions')->insertGetId([
                'question_text' => "Gate Question {$i} " . uniqid(),
                'question_type' => 'multiple_choice',
                'answer' => 'A', 'points' => 1,
                'approved' => 1,
                'created_by' => $this->creatorId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('exam_questions')->insert([
                'exam_id' => $examId, 'question_id' => $questionId,
                'order_number' => $i, 'points' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $examId;
    }

    /** The exam's canonical question ids (exam_questions order). */
    private function examQuestionIds(int $examId): array
    {
        return DB::table('exam_questions')
            ->where('exam_id', $examId)
            ->orderBy('order_number')
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * An ACTIVE FREE subscription — proves the gate is about the PLAN,
     * not about subscription presence or expiry edge cases.
     */
    private function freeStudent(): User
    {
        $user = User::factory()->create(['department_id' => $this->ownDeptId]);

        $freePlan = Plan::create(['name' => 'Free ' . uniqid(), 'price' => '0.00', 'duration_days' => 365, 'is_active' => true]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $freePlan->id,
            'start_date' => now()->subDays(10),
            'end_date' => now()->addMonths(11),
            'status' => 'active',
            'source' => 'admin',
        ]);

        return $user;
    }

    private function premiumStudent(): User
    {
        $user = User::factory()->create(['department_id' => $this->ownDeptId]);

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

    /** Question ids returned by a questions payload, in order (nested or flat shape). */
    private function questionIds($response): array
    {
        $json = $response->json();
        $list = is_array($json)
            ? ($json['data']['questions'] ?? $json['questions'] ?? (array_is_list($json) ? $json : []))
            : [];

        return array_map(fn ($row) => (int) ($row['question']['id'] ?? $row['id']), $list);
    }

    /** `limit_info` wherever the endpoint puts it (nested or flat). */
    private function limitInfo($response): ?array
    {
        $json = $response->json();

        return $json['data']['limit_info'] ?? $json['limit_info'] ?? null;
    }

    /** Assert a capped payload serves exactly the first N canonical questions with a premium lock. */
    private function assertPremiumPreview($response, int $examId, int $total): void
    {
        $response->assertOk();

        $info = $this->limitInfo($response);
        $this->assertNotNull($info, 'limit_info must tell the frontend about the cap');
        $this->assertTrue($info['has_limit']);
        $this->assertSame('premium', $info['lock']);
        $this->assertTrue($info['requires_upgrade']);
        $this->assertFalse($info['requires_auth']);
        $this->assertSame(10, $info['question_limit']);
        $this->assertSame($total, $info['total_questions']);
        $this->assertSame(10, $info['showing_questions']);
        $this->assertStringContainsString('Upgrade to Premium', $info['message']);

        // Exactly the first 10 canonical questions — questions 11+ are absent
        // from the payload entirely, so they can neither be read nor leak
        // answer / explanation / is_correct (spec §6).
        $canonical = $this->examQuestionIds($examId);
        $this->assertSame(array_slice($canonical, 0, 10), $this->questionIds($response));

        $content = $response->getContent();
        $this->assertStringNotContainsString('"explanation":"', $content);
        $this->assertStringNotContainsString('"is_correct":true', $content);
        $this->assertStringNotContainsString('"answer":"A"', $content);
        foreach (array_slice($canonical, 10) as $lockedId) {
            $this->assertSame(
                0,
                preg_match('/"id":\s*' . $lockedId . '\b/', $content),
                "locked question {$lockedId} leaked through the payload"
            );
        }
    }

    /* ── 1. Detail endpoints are metadata, not content ───────── */

    public function test_free_student_opens_premium_exam_metadata_on_both_detail_endpoints(): void
    {
        // Spec §7: the exam page must open (it hosts the free first-10
        // preview) — detail is title/counts metadata, never question content.
        $exam = $this->premiumExam();
        $student = $this->freeStudent();

        $authed = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}");
        $authed->assertOk()->assertJsonPath('data.id', $exam);
        $this->assertStringNotContainsString('question_text', $authed->getContent());

        $public = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/public/{$exam}");
        $public->assertOk()->assertJsonPath('id', $exam);
        $this->assertStringNotContainsString('question_text', $public->getContent());
    }

    /* ── 2. Eligible department → first-10 preview ───────────── */

    public function test_free_student_gets_first_ten_on_authed_questions_endpoint(): void
    {
        config(['services.premium.min_questions' => 5]); // department has 15 available questions
        $exam = $this->premiumExam();
        $this->assertTrue(PremiumEligibilityService::isEligible($this->ownDeptId));

        $student = $this->freeStudent();

        $this->assertPremiumPreview(
            $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions"),
            $exam,
            15
        );
    }

    public function test_free_student_gets_first_ten_on_public_questions_endpoint(): void
    {
        config(['services.premium.min_questions' => 5]);
        $exam = $this->premiumExam();
        $student = $this->freeStudent();

        $this->assertPremiumPreview(
            $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/public/{$exam}/questions"),
            $exam,
            15
        );
    }

    /* ── 3. Start creates a CAPPED attempt, not a refusal ────── */

    public function test_free_student_start_via_student_route_creates_a_capped_attempt(): void
    {
        config(['services.premium.min_questions' => 5]);
        $exam = $this->premiumExam();
        $student = $this->freeStudent();
        $canonical = $this->examQuestionIds($exam);

        $start = $this->actingAs($student, 'sanctum')->postJson("/api/v1/student/exams/{$exam}/start", [
            'exam_id' => $exam, 'mode' => 'test',
        ]);

        $start->assertOk();
        $attempt = ExamAttempt::find((int) $start->json('attempt.id'));

        $this->assertSame(10, (int) $attempt->total_questions, 'the attempt covers only the preview');
        $this->assertCount(10, $attempt->access_question_ids ?? []);
        $this->assertSame(
            array_slice($canonical, 0, 10),
            array_map('intval', $attempt->access_question_ids ?? []),
            'the attempt stores exactly the questions the student can see'
        );
    }

    public function test_free_student_start_via_public_route_creates_a_capped_attempt(): void
    {
        config(['services.premium.min_questions' => 5]);
        $exam = $this->premiumExam();
        $student = $this->freeStudent();
        $canonical = $this->examQuestionIds($exam);

        $start = $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/public/{$exam}/start", [
            'mode' => 'test',
        ]);

        $start->assertOk()
            ->assertJsonPath('access_info.questions_accessible', 10)
            ->assertJsonPath('access_info.total_questions', 15);

        $attempt = ExamAttempt::find((int) $start->json('attempt.id'));

        $this->assertSame(10, (int) $attempt->total_questions);
        $this->assertSame(
            array_slice($canonical, 0, 10),
            array_map('intval', $attempt->access_question_ids ?? []),
        );
    }

    /* ── 4. Department below the threshold → no Premium wall ─── */

    public function test_free_student_below_threshold_gets_full_access_on_both_questions_endpoints(): void
    {
        // Default threshold (400) — the department only has 15 questions.
        $this->assertSame(400, PremiumEligibilityService::minQuestions());
        $exam = $this->premiumExam();
        $this->assertFalse(PremiumEligibilityService::isEligible($this->ownDeptId));
        $student = $this->freeStudent();

        foreach (["/api/v1/exams/{$exam}/questions", "/api/v1/exams/public/{$exam}/questions"] as $url) {
            $response = $this->actingAs($student, 'sanctum')->getJson($url);

            $response->assertOk();
            $info = $this->limitInfo($response);
            $this->assertFalse($info['has_limit'], $url);
            $this->assertFalse($info['requires_upgrade'], $url);
            $this->assertSame(15, $info['total_questions'], $url);

            $this->assertCount(15, $this->questionIds($response), 'full access, no 10-question limit');
            $this->assertStringNotContainsString('Premium subscription required', $response->getContent(), $url);
        }
    }

    /* ── 5. Premium student → everything ─────────────────────── */

    public function test_premium_student_gets_full_access_to_the_same_exam(): void
    {
        config(['services.premium.min_questions' => 5]); // department IS eligible
        $exam = $this->premiumExam();
        $premium = $this->premiumStudent();

        // Detail opens (same as everyone in the right department) …
        $this->actingAs($premium, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk();

        // … and every question is served with no cap of any kind.
        foreach (["/api/v1/exams/{$exam}/questions", "/api/v1/exams/public/{$exam}/questions"] as $url) {
            $response = $this->actingAs($premium, 'sanctum')->getJson($url);

            $response->assertOk();
            $info = $this->limitInfo($response);
            $this->assertFalse($info['has_limit'], $url);
            $this->assertFalse($info['requires_upgrade'], $url);
            $this->assertCount(15, $this->questionIds($response), $url);
        }

        // A Premium attempt covers the WHOLE exam (uncapped).
        $start = $this->actingAs($premium, 'sanctum')->postJson("/api/v1/student/exams/{$exam}/start", [
            'exam_id' => $exam, 'mode' => 'test',
        ]);

        $start->assertOk();
        $attempt = ExamAttempt::find((int) $start->json('attempt.id'));
        $this->assertSame(15, (int) $attempt->total_questions);
        $this->assertEmpty($attempt->access_question_ids, 'an uncapped attempt stores no subset');
    }

    /* ── 6. Another department → denied, no attempt ──────────── */

    public function test_student_of_another_department_is_denied_on_every_content_endpoint(): void
    {
        config(['services.premium.min_questions' => 5]);
        $exam = $this->premiumExam();
        $foreign = User::factory()->create(['department_id' => $this->otherDeptId]);

        foreach ([
            "/api/v1/exams/{$exam}",
            "/api/v1/exams/{$exam}/questions",
            "/api/v1/exams/public/{$exam}/questions",
        ] as $url) {
            $response = $this->actingAs($foreign, 'sanctum')->getJson($url);

            $response->assertStatus(403);
            $this->assertSame('DEPARTMENT_MISMATCH', $response->json('error_code'), $url);
            $this->assertStringNotContainsString('question_text', $response->getContent(), $url);
        }

        foreach ([
            "/api/v1/student/exams/{$exam}/start" => ['exam_id' => $exam, 'mode' => 'test'],
            "/api/v1/exams/public/{$exam}/start" => ['mode' => 'test'],
        ] as $url => $body) {
            $response = $this->actingAs($foreign, 'sanctum')->postJson($url, $body);

            $response->assertStatus(403);
            $this->assertSame('DEPARTMENT_MISMATCH', $response->json('error_code'), $url);
        }

        // Gate means GATE: no attempt row may have been created.
        $this->assertDatabaseMissing('exam_attempts', ['exam_id' => $exam]);

        // The exam stays VISIBLE (metadata) — only opening its content is
        // denied, which is exactly "can see, cannot open" (spec §2).
        $this->actingAs($foreign, 'sanctum')
            ->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk()
            ->assertJsonPath('id', $exam);
    }
}
