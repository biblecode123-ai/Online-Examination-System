<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Study-mode completion scoring guarantees for ExamSubmissionService.
 *
 * The SPA study flow submits its completion payload with TEXT-ONLY answers
 * (the option's text/label, no selected_option_id). Locks in:
 *
 *   1. storeAnswer() resolves answer_text/selected_option against the
 *      question's real options (id, option_text, option_label) so the stored
 *      row carries the resolved selected_option_id;
 *   2. evaluate() therefore scores the answer correctly (a text-only correct
 *      choice is NOT recorded as wrong);
 *   3. when the same (attempt, question) is submitted twice, the LATEST
 *      answer wins (single active row, score recomputed) while the ORIGINAL
 *      choice is preserved in initial_selected_option_id with
 *      answer_change_count bumped and first_answered_at retained.
 */
class ExamSubmissionAnswerResolutionTest extends TestCase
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
    }

    /* ── fixtures ────────────────────────────────────────────── */

    /**
     * One exam (public, pass mark 50) with 2 MCQs worth 2 points each.
     * Q1 correct option text "Q1 option A"; Q2 correct option text "Q2 option B".
     * Returns option ids by correctness and the raw text/label payloads the
     * study flow would send.
     */
    private function examWithQuestions(): array
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Submission Resolution Cat', 'slug' => 'submission-resolution-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Submission Resolution Exam ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 120,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $correctOptionIds = [];
        $optionTexts = [];      // qId => [option_text => option_id]
        $optionLabels = [];     // qId => [option_label => option_id]

        $correctFor = [1 => 'A', 2 => 'B'];
        foreach ([1, 2] as $i) {
            $qId = (int) DB::table('questions')->insertGetId([
                'question_text' => "Resolution Q{$i}?",
                'question_type' => 'multiple_choice',
                'answer' => $correctFor[$i],
                'points' => 1,
                'created_by' => $creator->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['A', 'B', 'C', 'D'] as $label) {
                $optId = (int) DB::table('question_options')->insertGetId([
                    'question_id' => $qId,
                    'option_label' => strtolower($label),
                    'option_text' => "Q{$i} option {$label}",
                    'is_correct' => $label === $correctFor[$i] ? 1 : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $optionTexts[$qId]["Q{$i} option {$label}"] = $optId;
                $optionLabels[$qId][strtolower($label)] = $optId;
                if ($label === $correctFor[$i]) {
                    $correctOptionIds[$qId] = $optId;
                }
            }
            DB::table('exam_questions')->insert([
                'exam_id' => $examId, 'question_id' => $qId,
                'order_number' => $i, 'points' => 2,
            ]);
        }

        return [
            'exam_id' => $examId,
            'correct' => $correctOptionIds,
            'texts' => $optionTexts,
            'labels' => $optionLabels,
        ];
    }

    /* ── helpers ─────────────────────────────────────────────── */

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    private function student(): User
    {
        return User::factory()->create(['role_id' => $this->roleId('student')]);
    }

    private function makeAttempt(int $userId, int $examId): ExamAttempt
    {
        return ExamAttempt::create(['user_id' => $userId, 'exam_id' => $examId, 'status' => 'started']);
    }

    private function attemptUrl(int $attemptId): string
    {
        return "/api/v1/student/exams/attempts/{$attemptId}/submit";
    }

    /* ── tests ───────────────────────────────────────────────── */

    public function test_text_only_answers_are_resolved_to_option_ids_and_scored_correctly(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $q1 = array_key_first($data['correct']);
        $q2 = array_key_last($data['correct']);

        // Exactly what the study-mode completion payload sends: option TEXT,
        // no selected_option_id at all.
        $response = $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id), ['answers' => [
                ['question_id' => $q1, 'answer_text' => 'Q1 option A'],
                ['question_id' => $q2, 'answer_text' => 'Q2 option B'],
            ]])
            ->assertStatus(200);

        // Both resolved answers score. Score is a decimal column — compare
        // numerically since PDO delivers it as "100.00".
        $body = $response->json();
        $this->assertSame(2, (int) $body['correct_answers']);
        $this->assertSame(0, (int) $body['wrong_answers']);
        $this->assertSame(100.0, (float) $body['score']);

        $attempt->refresh();
        $this->assertSame('completed', $attempt->status);

        // Stored rows carry the RESOLVED option id, not just the text.
        foreach ([$q1, $q2] as $qId) {
            $row = StudentAnswer::where('attempt_id', $attempt->id)
                ->where('question_id', $qId)
                ->first();
            $this->assertNotNull($row, "answer row missing for question {$qId}");
            $this->assertSame($data['correct'][$qId], (int) $row->selected_option_id);
            $this->assertSame($qId === $q1 ? 'Q1 option A' : 'Q2 option B', $row->selected_option);
            $this->assertSame(1, (int) $row->is_correct);
            $this->assertNotNull($row->question_snapshot, 'question snapshot should be stored');
        }
    }

    public function test_label_only_answers_resolve_via_option_label(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $q1 = array_key_first($data['correct']);
        $q2 = array_key_last($data['correct']);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id), ['answers' => [
                // option_label form resolves even though no option TEXT equals it
                ['question_id' => $q1, 'answer_text' => 'a'],
                ['question_id' => $q2, 'answer_text' => 'b'],
            ]])
            ->assertStatus(200);
        $this->assertSame(2, (int) $response->json('correct_answers'));

        foreach ([$q1, $q2] as $qId) {
            $this->assertDatabaseHas('student_answers', [
                'attempt_id' => $attempt->id,
                'question_id' => $qId,
                'selected_option_id' => $data['correct'][$qId],
                'is_correct' => 1,
            ]);
        }
    }

    public function test_unresolvable_text_is_stored_but_scored_wrong(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $q1 = array_key_first($data['correct']);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id), ['answers' => [
                ['question_id' => $q1, 'answer_text' => 'not a real option'],
            ]])
            ->assertStatus(200);
        $this->assertSame(1, (int) $response->json('wrong_answers'));

        $row = StudentAnswer::where('attempt_id', $attempt->id)
            ->where('question_id', $q1)
            ->first();
        $this->assertSame('not a real option', $row->answer_text);
        $this->assertNull($row->selected_option_id, 'unmatched text must not fabricate an option id');
        $this->assertSame(0, (int) $row->is_correct);
    }

    public function test_revising_an_answer_keeps_latest_and_preserves_initial(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $q1 = array_key_first($data['correct']);
        $q2 = array_key_last($data['correct']);
        $wrongOptionId = $data['texts'][$q1]['Q1 option D'];

        // First pass: Q1 answered WRONG (text-only), Q2 correct.
        $response = $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id), ['answers' => [
                ['question_id' => $q1, 'answer_text' => 'Q1 option D'],
                ['question_id' => $q2, 'answer_text' => 'Q2 option B'],
            ]])
            ->assertStatus(200);
        $this->assertSame(1, (int) $response->json('correct_answers'));
        $this->assertSame(50.0, (float) $response->json('score'));

        $firstPass = StudentAnswer::where('attempt_id', $attempt->id)
            ->where('question_id', $q1)
            ->first();
        $this->assertSame($wrongOptionId, (int) $firstPass->selected_option_id);
        $this->assertSame(0, (int) $firstPass->answer_change_count);
        $this->assertNull($firstPass->initial_selected_option_id);
        $firstAnsweredAt = $firstPass->first_answered_at?->format('YmdHis');

        // Revision pass: the service supports resubmission (same attempt, same
        // question) — mirror the endpoint's completion guard reset.
        $attempt->update(['status' => 'started']);

        $service = app(\App\Services\ExamSubmissionService::class);
        $service->processSubmission($attempt, [
            ['question_id' => $q1, 'answer_text' => 'Q1 option A'],
            ['question_id' => $q2, 'answer_text' => 'Q2 option B'],
        ]);
        $attempt->refresh();

        // Latest answer wins and the score is recomputed (2/2 correct now).
        $this->assertSame('completed', $attempt->status);
        $this->assertSame(100.0, (float) $attempt->score);
        $this->assertSame(2, (int) $attempt->correct_answers);
        $this->assertSame(0, (int) $attempt->wrong_answers);

        // Exactly ONE active row per question (old row soft-deleted).
        $activeRows = StudentAnswer::where('attempt_id', $attempt->id)
            ->where('question_id', $q1)->get();
        $this->assertCount(1, $activeRows);
        $this->assertSame(2, StudentAnswer::withTrashed()
            ->where('attempt_id', $attempt->id)->where('question_id', $q1)->count());

        $revised = $activeRows->first();
        $this->assertSame($data['correct'][$q1], (int) $revised->selected_option_id);
        $this->assertSame(1, (int) $revised->is_correct);

        // Revision bookkeeping: change count bumped, ORIGINAL choice preserved.
        $this->assertSame(1, (int) $revised->answer_change_count);
        $this->assertSame($wrongOptionId, (int) $revised->initial_selected_option_id);
        $this->assertNotNull($revised->first_answered_at);
        if ($firstAnsweredAt !== null) {
            $this->assertSame(
                $firstAnsweredAt,
                $revised->first_answered_at->format('YmdHis'),
                'first_answered_at must be preserved across revisions'
            );
        }
    }
}
