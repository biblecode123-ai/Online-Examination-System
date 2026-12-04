<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Characterization tests for the IDOR (attempt-ownership) and server-side
 * scoring guarantees on the attempt lifecycle:
 *
 *   POST /api/v1/student/exams/attempts/{id}/submit   (ExamAttemptController::submitExam)
 *   GET  /api/v1/student/exams/attempts/{id}/result   (ExamAttemptController::getAttemptResult)
 *   GET  /api/v1/exam-attempts/{id}                   (ExamAttemptController::show)
 *   POST /api/v1/student/exams/attempts/{id}/answer   (StudentAnswerController::submitAnswer)
 *
 * Locks in: only the owner can submit/answer/read; admins can read;
 * scoring is computed server-side from the answer key and pivot points;
 * client-sent scores/points are ignored; out-of-exam questions are dropped.
 */
class AttemptOwnershipAndScoringTest extends TestCase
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

        // A student fixture needs a department so the exam-access gate decides
        // on the correct department rule (not a null-dept DEPARTMENT_MISMATCH).
        $this->ownDepartment = \App\Models\Department::factory()->create(['name' => 'Ownership Test Dep']);

        Cache::flush();
    }

    /* ── fixtures ────────────────────────────────────────────── */

    /**
     * One exam (public, pass mark 50) with 3 MCQs worth 2+3+5 = 10 points.
     * Keys: Q1→A, Q2→B, Q3→C. Returns option ids per question.
     */
    private ?\App\Models\Department $ownDepartment = null;
    private function examWithQuestions(): array
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Ownership Test Cat', 'slug' => 'ownership-test-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Ownership Test Exam ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 120,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $correctOptionIds = [];
        $points = [2, 3, 5];
        foreach ([1, 2, 3] as $i) {
            $qId = (int) DB::table('questions')->insertGetId([
                'question_text' => "Ownership Q{$i}?",
                'question_type' => 'multiple_choice',
                'answer' => ['A', 'B', 'C'][$i - 1],
                'points' => 1,
                'created_by' => $creator->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['A', 'B', 'C', 'D'] as $label) {
                $optId = DB::table('question_options')->insertGetId([
                    'question_id' => $qId,
                    'option_label' => strtolower($label),
                    'option_text' => "Q{$i} option {$label}",
                    'is_correct' => $label === ['A', 'B', 'C'][$i - 1] ? 1 : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($label === ['A', 'B', 'C'][$i - 1]) {
                    $correctOptionIds[$qId] = (int) $optId;
                }
            }
            DB::table('exam_questions')->insert([
                'exam_id' => $examId, 'question_id' => $qId,
                'order_number' => $i, 'points' => $points[$i - 1],
            ]);
        }

        return ['exam_id' => $examId, 'correct' => $correctOptionIds];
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

    private function makeAttempt(int $userId, int $examId): ExamAttempt
    {
        return ExamAttempt::create(['user_id' => $userId, 'exam_id' => $examId, 'status' => 'started']);
    }

    private function premiumExam(int $examId): void
    {
        DB::table('exams')->where('id', $examId)->update(['audience' => 'premium']);
    }

    /* ── IDOR: submission ────────────────────────────────────── */

    public function test_non_owner_cannot_submit_someone_elses_attempt(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attacker = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $payload = [[
            'question_id' => array_key_first($data['correct']),
            'selected_option_id' => $data['correct'][array_key_first($data['correct'])],
        ]];

        $this->actingAs($attacker, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), ['answers' => $payload])
            ->assertStatus(403);

        $this->assertDatabaseHas('exam_attempts', ['id' => $attempt->id, 'status' => 'started']);
        $this->assertDatabaseMissing('student_answers', ['attempt_id' => $attempt->id]);
    }

    private function attemptUrl(int $attemptId, string $action): string
    {
        return "/api/v1/student/exams/attempts/{$attemptId}/{$action}";
    }

    public function test_owner_can_submit_own_attempt(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $correct = array_values($data['correct']);

        $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), ['answers' => [
                ['question_id' => array_key_first($data['correct']), 'selected_option_id' => $correct[0]],
                ['question_id' => array_keys($data['correct'])[1], 'selected_option_id' => $correct[1]],
            ]])
            ->assertStatus(200);

        $attempt->refresh();
        $this->assertSame('completed', $attempt->status);
    }

    public function test_non_owner_cannot_read_result_of_foreign_attempt(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attacker = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);
        $attempt->update(['status' => 'completed', 'score' => 80]);

        $this->actingAs($attacker, 'sanctum')
            ->getJson($this->attemptUrl($attempt->id, 'result'))
            ->assertStatus(403);
    }

    public function test_owner_can_read_own_result(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);
        $attempt->update(['status' => 'completed', 'score' => 80]);

        $this->actingAs($owner, 'sanctum')
            ->getJson($this->attemptUrl($attempt->id, 'result'))
            ->assertStatus(200);
    }

    public function test_non_owner_cannot_show_foreign_attempt_via_exam_attempts_show(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attacker = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $this->actingAs($attacker, 'sanctum')
            ->getJson("/api/v1/exam-attempts/{$attempt->id}")
            ->assertStatus(403);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/exam-attempts/{$attempt->id}")
            ->assertStatus(200);
    }

    /* ── server-side scoring ─────────────────────────────────── */

    public function test_score_computed_server_side_from_answer_key_and_pivot_points(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $qids = array_keys($data['correct']);
        $correct = array_values($data['correct']);
        $wrongOption = (int) DB::table('question_options')
            ->where('question_id', $qids[2])->where('is_correct', 0)->value('id');

        // Q1 correct (2 pts) + Q2 correct (3 pts) + Q3 wrong (0) = 5/10 = 50%
        $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), ['answers' => [
                ['question_id' => $qids[0], 'selected_option_id' => $correct[0]],
                ['question_id' => $qids[1], 'selected_option_id' => $correct[1]],
                ['question_id' => $qids[2], 'selected_option_id' => $wrongOption],
            ]])
            ->assertStatus(200);

        $attempt->refresh();
        $this->assertSame(50.0, (float) $attempt->score);
        $this->assertSame(2, (int) $attempt->correct_answers);
        $this->assertSame(1, (int) $attempt->wrong_answers);
        $this->assertSame(3, (int) $attempt->total_questions);
        $this->assertSame(50, (int) DB::table('exam_attempts')->where('id', $attempt->id)->value('pass_mark'));
    }

    public function test_client_sent_score_fields_are_ignored(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $qids = array_keys($data['correct']);
        $correct = array_values($data['correct']);
        $wrongOption = (int) DB::table('question_options')
            ->where('question_id', $qids[0])->where('is_correct', 0)->value('id');

        // Student answers everything WRONG but tries to inflate score via payload
        $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), [
                'score' => 100,
                'passed' => 1,
                'answers' => [
                    ['question_id' => $qids[0], 'selected_option_id' => $wrongOption, 'is_correct' => true, 'points' => 999],
                    ['question_id' => $qids[1], 'selected_option_id' => $wrongOption, 'is_correct' => true, 'points' => 999],
                    ['question_id' => $qids[2], 'selected_option_id' => $wrongOption, 'is_correct' => true, 'points' => 999],
                ],
            ])
            ->assertStatus(200);

        $attempt->refresh();
        $this->assertSame(0.0, (float) $attempt->score);
        $this->assertSame(3, (int) $attempt->wrong_answers);
        $this->assertEquals(0, (int) DB::table('student_answers')->where('attempt_id', $attempt->id)->where('points', '>', 0)->count());
    }

    public function test_answers_for_questions_outside_the_exam_are_dropped(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $creatorId = (int) DB::table('exams')->where('id', $data['exam_id'])->value('created_by');
        $foreignQ = (int) DB::table('questions')->insertGetId([
            'question_text' => 'Not in this exam', 'question_type' => 'multiple_choice',
            'answer' => 'A', 'points' => 1, 'created_by' => $creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // A real, valid option - but belonging to a question outside this exam's pivot
        $foreignOpt = (int) DB::table('question_options')->insertGetId([
            'question_id' => $foreignQ,
            'option_label' => 'a', 'option_text' => 'Foreign option',
            'is_correct' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $qids = array_keys($data['correct']);
        $correct = array_values($data['correct']);

        $this->actingAs($owner, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), ['answers' => [
                ['question_id' => $foreignQ, 'selected_option_id' => $foreignOpt],
                ['question_id' => $qids[0], 'selected_option_id' => $correct[0]],
            ]])
            ->assertStatus(200);

        $this->assertDatabaseMissing('student_answers', ['attempt_id' => $attempt->id, 'question_id' => $foreignQ]);
        $this->assertDatabaseHas('student_answers', ['attempt_id' => $attempt->id, 'question_id' => $qids[0]]);
        $attempt->refresh();
        $this->assertSame(3, (int) $attempt->total_questions); // pivot defines the exam, not the payload
    }

    /* ── per-answer endpoint ─────────────────────────────────── */

    public function test_non_owner_cannot_store_answer_on_foreign_attempt(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attacker = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);

        $qids = array_keys($data['correct']);

        $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/student/exams/attempts/' . $attempt->id . '/answer', [
                'attempt_id' => $attempt->id,
                'question_id' => $qids[0],
                'selected_option' => 'a',
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('student_answers', ['attempt_id' => $attempt->id]);
    }

    public function test_owner_storing_answer_on_completed_attempt_is_rejected(): void
    {
        $data = $this->examWithQuestions();
        $owner = $this->student();
        $attempt = $this->makeAttempt($owner->id, $data['exam_id']);
        $attempt->update(['status' => 'completed']);

        $qids = array_keys($data['correct']);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/student/exams/attempts/' . $attempt->id . '/answer', [
                'attempt_id' => $attempt->id,
                'question_id' => $qids[0],
                'selected_option' => 'a',
            ])
            ->assertStatus(422);
    }

    /* ── free tier: public exams fully accessible ────────────── */

    public function test_free_tier_student_can_start_public_exam(): void
    {
        $data = $this->examWithQuestions(); // audience stays 'public'
        $free = $this->student(); // no premium entitlement

        $this->assertFalse($free->isPremium());

        $this->actingAs($free, 'sanctum')
            ->postJson('/api/v1/student/exams/' . $data['exam_id'] . '/start', ['exam_id' => $data['exam_id'], 'mode' => 'test'])
            ->assertStatus(200);
    }

    public function test_free_tier_student_can_fetch_public_exam_questions(): void
    {
        $data = $this->examWithQuestions();
        $free = $this->student();

        $this->actingAs($free, 'sanctum')
            ->getJson('/api/v1/exams/public/' . $data['exam_id'] . '/questions')
            ->assertStatus(200);
    }

    public function test_free_tier_student_can_submit_public_exam_and_get_scored(): void
    {
        $data = $this->examWithQuestions();
        $free = $this->student();
        $attempt = $this->makeAttempt($free->id, $data['exam_id']);

        $qids = array_keys($data['correct']);
        $correct = array_values($data['correct']);

        $this->actingAs($free, 'sanctum')
            ->postJson($this->attemptUrl($attempt->id, 'submit'), ['answers' => [
                ['question_id' => $qids[0], 'selected_option_id' => $correct[0]],
            ]])
            ->assertStatus(200)
            ->assertJsonPath('score', (string) '20.00'); // 2 of 10 pivot points = 20% (score persisted as decimal string)

        $attempt->refresh();
        $this->assertSame('completed', $attempt->status);
    }

    public function test_free_tier_student_cannot_start_premium_exam(): void
    {
        $data = $this->examWithQuestions();
        $this->premiumExam($data['exam_id']);
        $free = $this->student();

        $this->actingAs($free, 'sanctum')
            ->postJson('/api/v1/student/exams/' . $data['exam_id'] . '/start', ['exam_id' => $data['exam_id'], 'mode' => 'test'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'INSUFFICIENT_ENTITLEMENT');
    }
}
