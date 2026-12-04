<?php

namespace Tests\Feature;

use App\Models\AIQuestionExplanation;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AI explanation guard for study-mode submissions with active attempts on
 * other exams (`POST /api/v1/ai/explain-question`).
 *
 * The AI tutor hands back the correct answer, why wrong options are wrong and
 * a worked example — a full answer key in prose. Locks in:
 *
 *   1. an ACTIVE (started/in_progress) attempt in a timed mode ('test',
 *      'gaming') on ANY exam — including a different exam than the question's
 *      — blocks the request with 403;
 *   2. the guard runs BEFORE the cache lookup, so previously generated
 *      explanations are withheld too (no cache side-channel);
 *   3. study-mode attempts never block — the study page itself must keep
 *      working;
 *   4. completed/expired attempts do not block.
 *
 * Permission cases exercise the cache-hit path: the AI provider is not
 * configured under test, so a 200 can only come from the cached explanation —
 * which also proves the guard let a legitimate request reach it.
 */
class AIExplanationAttemptGuardTest extends TestCase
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
        Cache::flush();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    /**
     * One exam with a single multiple_choice question. Returns
     * [examId, questionId].
     */
    private function examWithQuestion(string $label): array
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);

        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => "AI Guard Cat {$label}", 'slug' => 'ai-guard-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => "AI Guard Exam {$label} " . uniqid(),
            'category_id' => $catId,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $questionId = (int) DB::table('questions')->insertGetId([
            'question_text' => "AI guard question for {$label}?",
            'question_type' => 'multiple_choice',
            'explanation' => 'Manual explanation.',
            'answer' => 'A',
            'points' => 1,
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['A', 'B', 'C'] as $label2) {
            DB::table('question_options')->insert([
                'question_id' => $questionId,
                'option_label' => strtolower($label2),
                'option_text' => "Option {$label2}",
                'is_correct' => $label2 === 'A' ? 1 : 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$examId, $questionId];
    }

    private function makeAttempt(User $student, int $examId, string $mode, string $status = 'started'): ExamAttempt
    {
        $attempt = ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $examId,
            'status' => $status,
        ]);
        // 'mode' is not fillable on ExamAttempt — force it like the study
        // page's attempt rows do.
        $attempt->forceFill(['mode' => $mode])->save();

        return $attempt;
    }

    private function seedCache(int $questionId, string $studentAnswer, string $explanation): void
    {
        AIQuestionExplanation::create([
            'question_id' => $questionId,
            'student_answer' => $studentAnswer,
            'ai_explanation' => $explanation,
        ]);
    }

    private function askExplanation(User $student, int $questionId, string $studentAnswer = 'I picked option B'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/ai/explain-question', [
                'question_id' => $questionId,
                'student_answer' => $studentAnswer,
            ]);
    }

    /* ── blocked cases ───────────────────────────────────────── */

    public function test_active_test_attempt_on_another_exam_blocks_with_403(): void
    {
        [, $questionId] = $this->examWithQuestion('target');
        [$otherExamId] = $this->examWithQuestion('other');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        // Mid-test on a DIFFERENT exam than the question's own exam.
        $this->makeAttempt($student, $otherExamId, 'test');

        // A cached explanation already exists for this exact answer — the
        // guard must still refuse (guard runs before the cache lookup).
        $this->seedCache($questionId, 'I picked option B', 'SECRET worked solution');

        $this->askExplanation($student, $questionId)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'AI explanations are unavailable while an exam attempt is in progress.'
            );

        // The cached prose answer key must not leak anywhere in the response.
        $this->assertStringNotContainsString('SECRET worked solution', $this->askExplanation($student, $questionId)->getContent());
    }

    public function test_active_gaming_attempt_blocks_with_403(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('gaming');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->makeAttempt($student, $examId, 'gaming');

        $this->askExplanation($student, $questionId)
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_in_progress_status_blocks_same_as_started(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('inprogress');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->makeAttempt($student, $examId, 'test', 'in_progress');

        $this->askExplanation($student, $questionId)->assertForbidden();
    }

    public function test_no_new_explanation_is_cached_while_blocked(): void
    {
        [, $questionId] = $this->examWithQuestion('nocache');
        [$otherExamId] = $this->examWithQuestion('nocache-other');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->makeAttempt($student, $otherExamId, 'test');

        $this->askExplanation($student, $questionId)->assertForbidden();

        $this->assertSame(
            0,
            AIQuestionExplanation::where('question_id', $questionId)->count(),
            'A blocked request must not populate the AI explanation cache.'
        );
    }

    /* ── permitted cases ─────────────────────────────────────── */

    public function test_study_mode_attempt_does_not_block(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('study');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        // The study page's own active attempt must not block AI help.
        $this->makeAttempt($student, $examId, 'study');
        $this->seedCache($questionId, 'I picked option B', 'Study-mode worked solution');

        $this->askExplanation($student, $questionId)
            ->assertOk()
            ->assertJsonPath('data.ai_explanation', 'Study-mode worked solution');
    }

    public function test_completed_attempt_does_not_block(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('done');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->makeAttempt($student, $examId, 'test', 'completed');
        $this->seedCache($questionId, 'I picked option B', 'Post-completion worked solution');

        $this->askExplanation($student, $questionId)
            ->assertOk()
            ->assertJsonPath('data.ai_explanation', 'Post-completion worked solution');
    }

    public function test_expired_attempt_does_not_block(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('expired');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $this->makeAttempt($student, $examId, 'test', 'expired');
        $this->seedCache($questionId, 'I picked option B', 'Post-expiry worked solution');

        $this->askExplanation($student, $questionId)->assertOk();
    }

    public function test_study_attempt_on_one_exam_does_not_lift_guard_from_timed_attempt_on_another(): void
    {
        [$examId, $questionId] = $this->examWithQuestion('mixed');
        [$otherExamId] = $this->examWithQuestion('mixed-other');
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        // A study attempt is fine, but the timed one on the other exam wins.
        $this->makeAttempt($student, $examId, 'study');
        $this->makeAttempt($student, $otherExamId, 'test');

        $this->askExplanation($student, $questionId)->assertForbidden();
    }

    /* ── auth surface ────────────────────────────────────────── */

    public function test_unauthenticated_requests_are_rejected_before_the_guard(): void
    {
        [, $questionId] = $this->examWithQuestion('guest');

        $this->postJson('/api/v1/ai/explain-question', [
            'question_id' => $questionId,
            'student_answer' => 'I picked option B',
        ])->assertUnauthorized();
    }
}
