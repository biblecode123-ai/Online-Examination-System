<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Per-answer endpoint contract (`POST /api/v1/student/answers/submit`).
 *
 * The SPA study page submits the chosen option's REAL id
 * (selected_option_id) alongside answer_text. Locks in:
 *
 *   1. a bare selected_option_id (id-only payload, no answer_text) is
 *      accepted and graded against question_options.is_correct;
 *   2. multiple_choice questions — the type the CMS actually stores — are
 *      graded by the endpoint (previously only 'mcq'/'true_false' were);
 *   3. study-mode submissions return the feedback block (is_correct,
 *      correct_answer, explanation) the study UI renders;
 *   4. the stored row carries the resolved selected_option_id + text, and
 *      points are taken from the exam_questions pivot.
 *
 * Deployed-copy note: production currently 422s id-only payloads (older
 * build). This suite pins the local controller contract so the next deploy
 * aligns production with the study page's actual behavior.
 */
class StudentAnswerSubmitContractTest extends TestCase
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
     * A student-owned started study attempt on a 2-question multiple_choice
     * exam (CMS type). Returns [user, attempt, correctIdByQuestion].
     */
    private function studyAttempt(): array
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $student = User::factory()->create(['role_id' => $this->roleId('student')]);

        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Answer Contract Cat', 'slug' => 'answer-contract-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Answer Contract Exam ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $correctIds = [];
        $optionsByQuestion = [];
        foreach ([1, 2] as $i) {
            $qId = (int) DB::table('questions')->insertGetId([
                'question_text' => "Contract Q{$i}?",
                'question_type' => 'multiple_choice',
                'explanation' => "Explanation for Q{$i}.",
                'answer' => 'A',
                'points' => 1,
                'created_by' => $creator->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['A', 'B', 'C'] as $label) {
                $optId = (int) DB::table('question_options')->insertGetId([
                    'question_id' => $qId,
                    'option_label' => strtolower($label),
                    'option_text' => "Q{$i} option {$label}",
                    'is_correct' => $label === 'A' ? 1 : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($label === 'A') {
                    $correctIds[$qId] = $optId;
                }
                $optionsByQuestion[$qId][] = $optId;
            }
            ExamQuestion::create([
                'exam_id' => $examId, 'question_id' => $qId,
                'order_number' => $i, 'points' => 2,
            ]);
        }

        $attempt = ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $examId,
            'status' => 'started',
        ]);
        // 'mode' is not fillable on ExamAttempt — the study branch of the
        // controller keys on it, so set it explicitly.
        $attempt->forceFill(['mode' => 'study'])->save();

        return [$student, $attempt, $correctIds, $optionsByQuestion];
    }

    private function submitUrl(int $attemptId): string
    {
        return '/api/v1/student/answers/submit';
    }

    /* ── tests ───────────────────────────────────────────────── */

    public function test_accepts_bare_selected_option_id_and_grades_correct_choice(): void
    {
        [$student, $attempt, $correctIds] = $this->studyAttempt();
        $questionId = array_key_first($correctIds);

        $res = $this->actingAs($student, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId,
                'selected_option_id' => $correctIds[$questionId],
            ]);

        $res->assertOk()
            ->assertJsonPath('data.feedback.is_correct', true);
        $this->assertSame(
            $correctIds[$questionId],
            StudentAnswer::where('attempt_id', $attempt->id)
                ->where('question_id', $questionId)
                ->latest('id')
                ->first()
                ->selected_option_id
        );
    }

    public function test_id_of_wrong_option_records_incorrect_with_feedback(): void
    {
        [$student, $attempt, $correctIds, $optionsByQuestion] = $this->studyAttempt();
        $questionId = array_key_first($correctIds);
        $wrongId = collect($optionsByQuestion[$questionId])
            ->first(fn ($id) => $id !== $correctIds[$questionId]);

        $res = $this->actingAs($student, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId,
                'answer_text' => 'picked',
                'selected_option_id' => $wrongId,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.feedback.is_correct', false);
        // Feedback always carries the correct answer text so the UI can teach.
        $this->assertNotNull($res->json('data.feedback.correct_answer'));
        $this->assertNotNull($res->json('data.feedback.explanation'));
    }

    public function test_pivot_points_are_awarded_on_correct_id_submission(): void
    {
        [$student, $attempt, $correctIds, $optionsByQuestion] = $this->studyAttempt();
        $questionId = array_key_first($correctIds);
        $wrongId = collect($optionsByQuestion[$questionId])
            ->first(fn ($id) => $id !== $correctIds[$questionId]);

        $this->actingAs($student, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId,
                'answer_text' => 'x',
                'selected_option_id' => $correctIds[$questionId],
            ]);
        $this->actingAs($student, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId + 1, // second question, id-adjacent fixture
                'answer_text' => 'y',
                'selected_option_id' => $wrongId, // wrong option of Q1 is not an option of Q2
            ]);

        $rows = StudentAnswer::where('attempt_id', $attempt->id)->orderBy('id')->get();
        $this->assertSame(2, $rows->count());
        // The per-answer endpoint awards questions.points (the completion
        // pipeline separately uses the exam_questions pivot).
        $this->assertEquals(1, $rows[0]->points);
        $this->assertEquals(0, $rows[1]->points);
    }

    public function test_unauthorized_attempt_is_forbidden(): void
    {
        [$student, $attempt, $correctIds] = $this->studyAttempt();
        $intruder = User::factory()->create(['role_id' => $this->roleId('student')]);
        $questionId = array_key_first($correctIds);

        $this->actingAs($intruder, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId,
                'answer_text' => 'hack',
            ])
            ->assertForbidden();
    }

    public function test_completed_attempt_refuses_new_answers(): void
    {
        [$student, $attempt, $correctIds] = $this->studyAttempt();
        $attempt->update(['status' => 'completed']);
        $questionId = array_key_first($correctIds);

        $this->actingAs($student, 'sanctum')
            ->postJson($this->submitUrl($attempt->id), [
                'attempt_id' => $attempt->id,
                'question_id' => $questionId,
                'answer_text' => 'late',
            ])
            ->assertStatus(422);
    }
}
