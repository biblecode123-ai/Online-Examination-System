<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamMode;
use App\Models\User;
use App\Models\XpAward;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quiz-as-exam-category attempts run through the STANDARD exam flow in gaming
 * mode (the only mode the quiz category allows). Locks in the full contract:
 *
 *   1. a free student can START a quiz via /student/exams/{id}/start with
 *      mode=gaming (no premium required — the quiz engine never demanded it);
 *   2. an ongoing attempt RESUMES with 200 + the same attempt id (never 422);
 *   3. a completed attempt cannot be re-started (QUIZ_ALREADY_COMPLETED);
 *   4. completing through the exam submit endpoint stores the answers, marks
 *      the attempt completed, AND awards the quiz gamification (per-question
 *      XP, participation streak) exactly like the quiz-engine path —
 *      idempotently (a replay cannot double-award).
 */
class QuizGamingModeFlowTest extends TestCase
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

        // Role fixtures (student/admin) for the User factory — same pattern
        // as ExamSubmissionAnswerResolutionTest.
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        // A student fixture needs a department so the exam-access gate decides
        // on the correct department rule (not a null-dept DEPARTMENT_MISMATCH).
        $this->ownDepartment = \App\Models\Department::factory()->create(['name' => 'Quiz Gaming Dep']);

        // The student start route resolves `mode` against the exam_modes
        // catalog BEFORE any entitlement/quiz logic — without a `gaming` row
        // the request 422s on "Unknown exam mode" and never reaches the quiz
        // path (same trap PremiumExamGateTest documents for test/study).
        ExamMode::firstOrCreate(['name' => 'gaming'], ['description' => 'Gaming mode']);
        Cache::flush();
    }

    /* ── fixtures ────────────────────────────────────────────── */

    /** A published quiz-category exam with one MCQ (option A correct). */
    private ?\App\Models\Department $ownDepartment = null;
    private function quizExam(): int
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Quiz', 'slug' => 'quiz',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Gaming Flow Quiz ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 30,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $qId = (int) DB::table('questions')->insertGetId([
            'question_text' => '2 + 2 = ?',
            'question_type' => 'multiple_choice',
            'answer' => 'A',
            'points' => 1,
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['A', 'B'] as $label) {
            DB::table('question_options')->insertGetId([
                'question_id' => $qId,
                'option_label' => strtolower($label),
                'option_text' => $label === 'A' ? '4' : '5',
                'is_correct' => $label === 'A' ? 1 : 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('exam_questions')->insert([
            'exam_id' => $examId, 'question_id' => $qId,
            'order_number' => 1, 'points' => 1,
        ]);

        return $examId;
    }

    /* ── helpers ─────────────────────────────────────────────── */

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    /**
     * A department-bearing student (the standard fixture for every rule test).
     */
    private function student(): User
    {
        return User::factory()->create(['role_id' => $this->roleId('student'), 'department_id' => $this->ownDepartment->id]);
    }

    private function startUrl(int $examId): string
    {
        return "/api/v1/student/exams/{$examId}/start";
    }

    private function submitUrl(int $attemptId): string
    {
        return "/api/v1/student/exams/attempts/{$attemptId}/submit";
    }

    /* ── tests ───────────────────────────────────────────────── */

    public function test_free_student_can_start_a_quiz_in_gaming_mode(): void
    {
        $examId = $this->quizExam();
        $owner = $this->student();

        $body = $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(200)
            ->json();

        // New attempt handed back with the gaming mode persisted.
        $attemptId = (int) $body['attempt']['id'];
        $this->assertGreaterThan(0, $attemptId);
        $this->assertSame('started', $body['attempt']['status']);

        $attempt = ExamAttempt::find($attemptId);
        $this->assertSame('gaming', $attempt->examMode?->name, 'gaming mode must be persisted for analytics');

        // The gaming premium rule must NOT gate quizzes: a FREE student got in.
        $this->assertFalse($owner->isPremium());
    }

    public function test_ongoing_quiz_attempt_resumes_with_the_same_attempt_id(): void
    {
        $examId = $this->quizExam();
        $owner = $this->student();

        $firstId = (int) $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(200)
            ->json()['attempt']['id'];

        // Second call must resume (200 with the SAME attempt), not 422.
        $body = $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(200)
            ->json();

        $this->assertTrue((bool) ($body['resumed'] ?? false));
        $this->assertSame($firstId, (int) $body['attempt']['id']);
        $this->assertSame(1, ExamAttempt::where('user_id', $owner->id)->where('exam_id', $examId)->count());
    }

    public function test_completed_quiz_cannot_be_restarted(): void
    {
        $examId = $this->quizExam();
        $owner = $this->student();

        $attemptId = (int) $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(200)
            ->json()['attempt']['id'];

        // Complete the attempt through the standard exam submit endpoint.
        $qId = (int) DB::table('exam_questions')->where('exam_id', $examId)->value('question_id');
        $correctOptionId = (int) DB::table('question_options')
            ->where('question_id', $qId)->where('is_correct', 1)->value('id');

        $this->actingAs($owner, 'sanctum')
            ->postJson($this->submitUrl($attemptId), [
                'answers' => [
                    ['question_id' => $qId, 'selected_option_id' => $correctOptionId],
                ],
                'time_taken' => 12,
            ])
            ->assertStatus(200);

        // Restart must be refused with the quiz once-only semantics.
        $body = $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(422)
            ->json();

        $this->assertSame('QUIZ_ALREADY_COMPLETED', $body['error_code'] ?? '');
    }

    public function test_completing_a_quiz_via_exam_flow_awards_gamification_idempotently(): void
    {
        $examId = $this->quizExam();
        $owner = $this->student();

        $attemptId = (int) $this->actingAs($owner, 'sanctum')
            ->postJson($this->startUrl($examId), ['exam_id' => $examId, 'mode' => 'gaming'])
            ->assertStatus(200)
            ->json()['attempt']['id'];

        $qId = (int) DB::table('exam_questions')->where('exam_id', $examId)->value('question_id');
        $correctOptionId = (int) DB::table('question_options')
            ->where('question_id', $qId)->where('is_correct', 1)->value('id');

        $this->actingAs($owner, 'sanctum')
            ->postJson($this->submitUrl($attemptId), [
                'answers' => [
                    ['question_id' => $qId, 'selected_option_id' => $correctOptionId],
                ],
                'time_taken' => 10,
            ])
            ->assertStatus(200);

        // Attempt graded + completed by the standard pipeline…
        $attempt = ExamAttempt::find($attemptId);
        $this->assertSame('completed', $attempt->status);
        $this->assertSame(1, (int) $attempt->correct_answers);

        // …AND the quiz gamification landed: one XP award for the correct
        // question (quiz-engine idempotency key shape) + a participation streak.
        $this->assertSame(1, XpAward::where('user_id', $owner->id)
            ->where('source_type', XpAward::SOURCE_QUESTION_CORRECT)
            ->where('exam_id', $examId)
            ->count());
        $this->assertDatabaseHas('xp_awards', [
            'user_id' => $owner->id,
            'idempotency_key' => "quiz:{$attemptId}:question:{$qId}",
        ]);
        $this->assertDatabaseHas('streaks', ['user_id' => $owner->id, 'current_streak' => 1]);

        // Idempotency: replaying the completion cannot double-award.
        $this->actingAs($owner, 'sanctum')
            ->postJson($this->submitUrl($attemptId), [
                'answers' => [
                    ['question_id' => $qId, 'selected_option_id' => $correctOptionId],
                ],
            ])
            ->assertStatus(422); // "already completed" — guarded upstream

        $this->assertSame(1, XpAward::where('user_id', $owner->id)
            ->where('source_type', XpAward::SOURCE_QUESTION_CORRECT)
            ->count());
    }
}
