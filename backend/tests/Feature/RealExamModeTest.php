<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Services\RealExam\RealExamPasswordService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real Exam Mode — Phase 1 foundation.
 *
 * Covers the spec's mandatory guarantees: hashed passwords with transparent
 * legacy upgrade, availability windows, attempt limits, concurrent-session
 * protection, server-authoritative timer, student-safe question payloads,
 * idempotent answer saves, IDOR rejection, violation threshold auto-submit,
 * backend grading, and expiry finalization.
 */
class RealExamModeTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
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
        $this->ownDepartment = \App\Models\Department::factory()->create(['name' => 'Real Exam Dep']);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function realExam(array $overrides = []): Exam
    {
        // Resolve the category by slug from the DB (never a hardcoded id).
        $cat = ExamCategory::firstOrCreate(
            ['slug' => 'real-exam'],
            ['name' => 'Real Exam', 'created_at' => now(), 'updated_at' => now()]
        );

        $creator = User::factory()->student()->create(['department_id' => $this->ownDepartment->id]);

        $exam = Exam::create(array_merge([
            'exam_title' => 'Real Exam ' . uniqid(),
            'category_id' => $cat->id,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
        ], $overrides));

        RealExamPasswordService::setPassword($exam, 'exam-pass');

        return $exam->fresh();
    }

    /** @return array<int, int> questionId => correctOptionId */
    private function attachQuestions(Exam $exam, int $count): array
    {
        $map = [];
        for ($i = 1; $i <= $count; $i++) {
            $q = Question::factory()->create(['approved' => true]);
            $correct = QuestionOption::factory()->create(['question_id' => $q->id, 'is_correct' => true]);
            QuestionOption::factory()->count(3)->create(['question_id' => $q->id, 'is_correct' => false]);
            DB::table('exam_questions')->insert([
                'exam_id' => $exam->id,
                'question_id' => $q->id,
                'order_number' => $i,
            ]);
            $map[$q->id] = $correct->id;
        }

        return $map;
    }

    private ?\App\Models\Department $ownDepartment = null;

    /**
     * A department-bearing student (the standard fixture for every rule test).
     */
    private function student(): User
    {
        return User::factory()->student()->create(['department_id' => $this->ownDepartment->id]);
    }

    private function startAttempt(Exam $exam, User $student): array
    {
        $res = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass']);

        $res->assertStatus(200);

        return $res->json('data');
    }

    /* ── password ────────────────────────────────────────────── */

    /** @test */
    public function legacy_plaintext_password_is_upgraded_to_a_hash_on_first_success()
    {
        $exam = $this->realExam();
        // Simulate a pre-feature exam: plaintext column, no hash.
        $exam->forceFill(['exam_password_hash' => null, 'password' => 'legacy-secret'])->save();

        $this->actingAs($this->student(), 'sanctum')->postJson("/api/v1/real-exams/{$exam->id}/verify-password", ['password' => 'legacy-secret'])->assertStatus(200);

        $exam->refresh();
        $this->assertNotNull($exam->exam_password_hash, 'legacy password must be re-hashed transparently');
        $this->assertNotSame('legacy-secret', $exam->exam_password_hash);
        $this->assertNull($exam->password, 'plaintext column must be cleared after upgrade');

        // Second verification goes through the hash path.
        $this->actingAs($this->student(), 'sanctum')->postJson("/api/v1/real-exams/{$exam->id}/verify-password", ['password' => 'legacy-secret'])->assertStatus(200);
    }

    /** @test */
    public function wrong_password_is_rejected_and_changes_nothing()
    {
        $exam = $this->realExam();
        $hashBefore = $exam->exam_password_hash;

        $res = $this->actingAs($this->student(), 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/verify-password", ['password' => 'nope']);

        $res->assertStatus(422);
        $this->assertSame($hashBefore, $exam->fresh()->exam_password_hash);
        $this->assertStringNotContainsString('exam-pass', $res->getContent());
        $this->assertStringNotContainsString((string) $hashBefore, $res->getContent());
    }

    /** @test */
    public function non_real_exam_is_invisible_to_the_real_exam_api()
    {
        $cat = ExamCategory::create(['name' => 'Plain Cat', 'slug' => 'plain-cat-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $exam = Exam::create([
            'exam_title' => 'Plain Exam', 'category_id' => $cat->id, 'total_time' => 60,
            'passing_percentage' => 50, 'is_active' => 1, 'audience' => 'public',
            'created_by' => $this->student()->id,
        ]);

        $this->actingAs($this->student(), 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/verify-password", ['password' => 'x'])
            ->assertStatus(404);
    }

    /* ── availability window ─────────────────────────────────── */

    /** @test */
    public function closed_exam_window_is_rejected()
    {
        $exam = $this->realExam(['active_until' => now()->subHour()]);

        $this->actingAs($this->student(), 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass'])
            ->assertStatus(403);
    }

    /** @test */
    public function exam_that_has_not_opened_yet_is_rejected()
    {
        $exam = $this->realExam(['active_from' => now()->addDay()]);

        $this->actingAs($this->student(), 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass'])
            ->assertStatus(403);
    }

    /* ── start / concurrent sessions ─────────────────────────── */

    /** @test */
    public function start_creates_attempt_with_server_authoritative_timer()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 2);
        $student = $this->student();

        $res = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass']);

        $res->assertStatus(200)
            ->assertJsonPath('data.total_questions', 2)
            ->assertJsonPath('data.total_questions', 2);

        $attempt = ExamAttempt::findOrFail($res->json('data.attempt_id'));
        $this->assertSame('active', $attempt->attempt_status);
        $this->assertNotNull($attempt->expires_at, 'expires_at must be server-computed');
        $this->assertEqualsWithDelta(
            $attempt->start_time->timestamp + 3600,
            $attempt->expires_at->timestamp,
            5,
            'expires_at must equal start_time + 60 min'
        );
        $this->assertNotNull($attempt->session_token_hash);
        $this->assertCount(2, $attempt->question_order, 'stable per-attempt question order must be persisted');
    }

    /** @test */
    public function second_start_resumes_the_existing_session_and_never_resets_the_timer()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $student = $this->student();

        $first = $this->startAttempt($exam, $student);
        $expiresBefore = ExamAttempt::findOrFail($first['attempt_id'])->expires_at->timestamp;

        // Simulate time passing, then a refresh/re-entry.
        $this->travel(10)->minutes();

        $second = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass'])
            ->assertStatus(200)
            ->assertJsonPath('data.attempt_id', $first['attempt_id'])
            ->json('data');

        $attempt = ExamAttempt::findOrFail($first['attempt_id']);
        $this->assertSame($expiresBefore, $attempt->expires_at->timestamp, 'timer must never reset');
        $this->assertEqualsWithDelta(
            $expiresBefore - now()->timestamp,
            $second['remaining_seconds'],
            5,
            'remaining time must reflect elapsed time, not a fresh clock'
        );
        $this->assertSame(1, ExamAttempt::where('exam_id', $exam->id)->where('user_id', $student->id)->count());
        $this->assertTrue(
            ExamAttemptEvent::where('attempt_id', $first['attempt_id'])->where('event_type', 'EXAM_RESUMED')->exists()
        );
    }

    /** @test */
    public function attempt_limit_is_enforced_after_a_completed_attempt()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $student = $this->student();

        $first = $this->startAttempt($exam, $student);
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$first['attempt_id']}/submit", [])
            ->assertStatus(200);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass'])
            ->assertStatus(403);
    }

    /* ── question security ───────────────────────────────────── */

    /** @test */
    public function questions_payload_is_student_safe()
    {
        // Deterministic order so insertion-order assertions hold.
        $exam = $this->realExam(['real_exam_settings' => ['randomize_questions' => false]]);
        $map = $this->attachQuestions($exam, 3);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);

        $res = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$attempt['attempt_id']}/questions")
            ->assertStatus(200);

        $body = $res->getContent();
        foreach (['is_correct', 'explanation', 'correct_answer', '"answer"'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "questions payload must never contain {$leak}");
        }

        $questions = $res->json('data.questions');
        $this->assertCount(3, $questions);
        $this->assertSame(
            array_values(array_map('intval', array_keys($map))),
            array_map('intval', array_column($questions, 'id'))
        );
        foreach ($questions as $q) {
            $this->assertArrayHasKey('question_text', $q);
            $this->assertArrayHasKey('points', $q);
            foreach ($q['options'] as $opt) {
                $this->assertSame(['id', 'option_text'], array_keys($opt), 'options expose only id + text');
            }
        }
    }

    /** @test */
    public function question_order_is_stable_across_refreshes()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 5);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);

        $first = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$attempt['attempt_id']}/questions")->json('data.questions');
        $second = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$attempt['attempt_id']}/questions")->json('data.questions');

        $this->assertSame(array_column($first, 'id'), array_column($second, 'id'));
    }

    /* ── IDOR ────────────────────────────────────────────────── */

    /** @test */
    public function another_students_attempt_is_invisible_everywhere()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $owner = $this->student();
        $attacker = $this->student();
        $attempt = $this->startAttempt($exam, $owner);
        $id = $attempt['attempt_id'];

        $attackerRoutes = [
            ['getJson', "/api/v1/real-exam-attempts/{$id}"],
            ['getJson', "/api/v1/real-exam-attempts/{$id}/questions"],
            ['postJson', "/api/v1/real-exam-attempts/{$id}/answers"],
            ['postJson', "/api/v1/real-exam-attempts/{$id}/heartbeat"],
            ['postJson', "/api/v1/real-exam-attempts/{$id}/events"],
            ['postJson', "/api/v1/real-exam-attempts/{$id}/submit"],
        ];

        foreach ($attackerRoutes as [$method, $url]) {
            $this->actingAs($attacker, 'sanctum')
                ->{$method}($url, ['question_id' => 1, 'option_id' => 1, 'event_type' => 'TAB_SWITCH'])
                ->assertStatus(404);
        }

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$id}")
            ->assertStatus(200);
    }

    /* ── answers ─────────────────────────────────────────────── */

    /** @test */
    public function answers_validate_question_and_option_ownership()
    {
        $exam = $this->realExam();
        $map = $this->attachQuestions($exam, 2);
        $otherExam = $this->realExam();
        $foreignQ = array_key_first($this->attachQuestions($otherExam, 1));
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $qid = array_key_first($map);
        $wrongOption = QuestionOption::where('question_id', $qid)->where('is_correct', false)->first()->id;

        $base = "/api/v1/real-exam-attempts/{$attempt['attempt_id']}/answers";

        $this->actingAs($student, 'sanctum')
            ->postJson($base, ['question_id' => $foreignQ, 'option_id' => 1])
            ->assertStatus(422);

        $this->actingAs($student, 'sanctum')
            ->postJson($base, ['question_id' => $qid, 'option_id' => $wrongOption + 99999])
            ->assertStatus(422);

        $this->actingAs($student, 'sanctum')
            ->postJson($base, ['question_id' => $qid, 'option_id' => $map[$qid]])
            ->assertStatus(200)
            ->assertJsonPath('data.saved', true);
    }

    /** @test */
    public function repeated_answer_saves_are_idempotent()
    {
        $exam = $this->realExam();
        $map = $this->attachQuestions($exam, 1);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $qid = array_key_first($map);
        $base = "/api/v1/real-exam-attempts/{$attempt['attempt_id']}/answers";

        foreach ([$map[$qid], array_values($map)[0]] as $optionId) {
            $this->actingAs($student, 'sanctum')
                ->postJson($base, ['question_id' => $qid, 'option_id' => $optionId])
                ->assertStatus(200);
        }

        $this->assertSame(1, StudentAnswer::where('attempt_id', $attempt['attempt_id'])
            ->where('question_id', $qid)->count(), 'retries must upsert, never duplicate');
    }

    /* ── heartbeat ───────────────────────────────────────────── */

    /** @test */
    public function heartbeat_reports_server_time_and_does_not_extend_expiry()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $id = $attempt['attempt_id'];
        $expires = ExamAttempt::findOrFail($id)->expires_at->timestamp;

        $this->travel(5)->minutes();

        $res = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/heartbeat", [])
            ->assertStatus(200);

        $this->assertNotNull($res->json('data.server_time'));
        $this->assertNotNull($res->json('data.remaining_seconds'));
        $this->assertSame($expires, ExamAttempt::findOrFail($id)->expires_at->timestamp, 'heartbeat must not extend the timer');
        $this->assertNotNull(ExamAttempt::findOrFail($id)->last_activity_at);
    }

    /* ── events / violation threshold ────────────────────────── */

    /** @test */
    public function violation_threshold_auto_submits_and_records_critical_event()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $exam->forceFill(['real_exam_settings' => ['violation_threshold' => 2]])->save();

        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $id = $attempt['attempt_id'];
        $events = "/api/v1/real-exam-attempts/{$id}/events";

        $res = $this->actingAs($student, 'sanctum')
            ->postJson($events, ['event_type' => 'TAB_SWITCH'])
            ->assertStatus(200);
        $this->assertSame(1, $res->json('data.violation_score'));
        $this->assertFalse($res->json('data.auto_submitted'));

        $res = $this->actingAs($student, 'sanctum')
            ->postJson($events, ['event_type' => 'TAB_SWITCH'])
            ->assertStatus(200);
        $this->assertSame(2, $res->json('data.violation_score'));
        $this->assertTrue($res->json('data.auto_submitted'), 'threshold must auto-submit');

        $attemptRow = ExamAttempt::findOrFail($id);
        $this->assertSame('submitted', $attemptRow->attempt_status);
        $this->assertNotNull($attemptRow->auto_submitted_at);
        $this->assertTrue(ExamAttemptEvent::where('attempt_id', $id)->where('event_type', 'VIOLATION_THRESHOLD_REACHED')->exists());
        $this->assertTrue(ExamAttemptEvent::where('attempt_id', $id)->where('event_type', 'AUTO_SUBMITTED')->exists());

        // Closed attempt rejects further events and answers.
        $this->actingAs($student, 'sanctum')
            ->postJson($events, ['event_type' => 'TAB_SWITCH'])
            ->assertStatus(422);
    }

    /** @test */
    public function unknown_and_zero_weight_events_behave_per_policy()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $events = "/api/v1/real-exam-attempts/{$attempt['attempt_id']}/events";

        $this->actingAs($student, 'sanctum')
            ->postJson($events, ['event_type' => 'NOT_A_REAL_EVENT'])
            ->assertStatus(422);

        // Zero-weight browser noise is audited but never penalized.
        $res = $this->actingAs($student, 'sanctum')
            ->postJson($events, ['event_type' => 'WINDOW_BLUR'])
            ->assertStatus(200);
        $this->assertSame(0, $res->json('data.violation_score'));
    }

    /* ── submission + grading ────────────────────────────────── */

    /** @test */
    public function submission_is_graded_by_the_backend_and_idempotent()
    {
        $exam = $this->realExam();
        $map = $this->attachQuestions($exam, 2);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $id = $attempt['attempt_id'];

        // Answer both questions correctly.
        foreach ($map as $qid => $optionId) {
            $this->actingAs($student, 'sanctum')
                ->postJson("/api/v1/real-exam-attempts/{$id}/answers", ['question_id' => $qid, 'option_id' => $optionId])
                ->assertStatus(200);
        }

        $res = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/submit", [])
            ->assertStatus(200);

        $this->assertTrue($res->json('data.passed'));
        $this->assertFalse($res->json('data.auto_submitted'));

        $resubmit = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/submit", [])
            ->assertStatus(200);
        $this->assertTrue($resubmit->json('data.already_submitted'), 'double submit must be idempotent');
        $this->assertSame(1, ExamAttemptEvent::where('attempt_id', $id)->where('event_type', 'EXAM_SUBMITTED')->count());
        $this->assertNull(ExamAttempt::findOrFail($id)->auto_submitted_at, 'manual submit must not be flagged auto');
    }


    /* ── client tamper ───────────────────────────────────────── */

    /** @test */
    public function client_cannot_influence_scoring_via_auto_flag()
    {
        $exam = $this->realExam();
        $this->attachQuestions($exam, 1);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $id = $attempt['attempt_id'];

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/submit", ['auto' => true, 'score' => 100])
            ->assertStatus(200);

        $row = ExamAttempt::findOrFail($id);
        $this->assertNull($row->auto_submitted_at, 'an unexpired attempt must never be marked auto-submitted by the client');
    }

    /* ── expiry ──────────────────────────────────────────────── */

    /** @test */
    public function expired_attempt_finalizes_on_first_server_contact()
    {
        $exam = $this->realExam();
        $map = $this->attachQuestions($exam, 1);
        $student = $this->student();
        $attempt = $this->startAttempt($exam, $student);
        $id = $attempt['attempt_id'];

        // Answer correctly, then let the timer die.
        $qid = array_key_first($map);
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/answers", ['question_id' => $qid, 'option_id' => $map[$qid]])
            ->assertStatus(200);

        ExamAttempt::whereKey($id)->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$id}")
            ->assertStatus(200);

        $row = ExamAttempt::findOrFail($id);
        $this->assertSame('submitted', $row->attempt_status, 'expired attempt must finalize server-side');
        $this->assertTrue((bool) $row->time_expired);
        $this->assertNotNull($row->auto_submitted_at);

        // Post-expiry writes are rejected.
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$id}/answers", ['question_id' => $qid, 'option_id' => $map[$qid]])
            ->assertStatus(422);

        $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$id}/questions")
            ->assertStatus(423);
    }
}
