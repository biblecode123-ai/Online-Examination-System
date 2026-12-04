<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Services\RealExam\RealExamPasswordService;
use App\Services\RealExam\RealExamSettings;
use App\Support\RealExamEventTypes;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Warn-then-lock escalation for Real Exam mode:
 * warn event on crossing escalation_warn_at, attempt lock on crossing
 * escalation_lock_at (auto-submit off), password re-auth to unlock,
 * and auto-submit taking precedence when enabled.
 */
class RealExamEscalationTest extends TestCase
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
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function realExam(array $settings = []): Exam
    {
        $cat = ExamCategory::firstOrCreate(
            ['slug' => 'real-exam'],
            ['name' => 'Real Exam', 'created_at' => now(), 'updated_at' => now()]
        );

        $exam = Exam::create([
            'exam_title' => 'Escalation Exam ' . uniqid(),
            'category_id' => $cat->id,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => User::factory()->student()->create()->id,
            'real_exam_settings' => array_merge(
                ['auto_submit_on_threshold' => false, 'escalation_warn_at' => 2, 'escalation_lock_at' => 4],
                $settings
            ),
        ]);

        RealExamPasswordService::setPassword($exam, 'exam-pass');

        return $exam->fresh();
    }

    private function department(): \App\Models\Department
    {
        // CheckDepartmentAccess requires every student to have a selected
        // department before ANY department-gated content route (including
        // /real-exams/{id}/start) can be reached. Fixtures must provide one.
        $exitCategory = ExamCategory::firstOrCreate(
            ['slug' => 'exit-exam'],
            ['name' => 'Exit Exam', 'created_at' => now(), 'updated_at' => now()]
        );

        return \App\Models\Department::firstOrCreate(
            ['name' => 'Escalation Test Department'],
            ['exam_category_id' => $exitCategory->id]
        );
    }

    private function student(): User
    {
        return User::factory()->student()->create([
            'password' => bcrypt('student-secret'),
            'department_id' => $this->department()->id,
        ]);
    }

    private function startAttempt(Exam $exam, User $student): int
    {
        $res = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$exam->id}/start", ['password' => 'exam-pass'])
            ->assertStatus(200);

        return (int) $res->json('data.attempt_id');
    }

    private function report(User $student, int $attemptId, string $type = 'TAB_SWITCH'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/events", ['event_type' => $type]);
    }

    /* ── warn escalation ─────────────────────────────────────── */

    /** @test */
    public function warn_event_fires_once_when_score_crosses_the_warn_threshold()
    {
        $exam = $this->realExam(); // warn at 2
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        // 2 x TAB_SWITCH (weight 1 each) crosses warn at 2.
        $this->report($student, $attemptId);
        $this->report($student, $attemptId);

        $warned = ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_WARNED)
            ->count();
        $this->assertSame(1, $warned, 'warn must fire exactly once');

        // Third violation: warn must NOT fire again.
        $this->report($student, $attemptId);
        $this->assertSame(1, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_WARNED)->count());
    }

    /** @test */
    public function weight_0_events_never_trigger_escalation()
    {
        $exam = $this->realExam();
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        // WINDOW_BLUR has weight 0 - many of them must not warn or lock.
        for ($i = 0; $i < 8; $i++) {
            $this->report($student, $attemptId, 'WINDOW_BLUR');
        }

        $this->assertSame(0, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_WARNED)->count());
        $this->assertSame(0, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_LOCKED)->count());

        $this->assertSame('active', ExamAttempt::findOrFail($attemptId)->attempt_status);
    }

    /** @test */
    public function attempt_locks_at_the_lock_threshold_and_rejects_answer_saves()
    {
        $exam = $this->realExam(); // lock at 4
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        for ($i = 0; $i < 4; $i++) {
            $this->report($student, $attemptId);
        }

        $attempt = ExamAttempt::findOrFail($attemptId);
        $this->assertSame('locked', $attempt->attempt_status);
        $this->assertSame(1, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_LOCKED)->count());

        // While locked: answers rejected with 423.
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/answers", [
                'question_id' => 999999, 'option_id' => null,
            ])->assertStatus(423);
    }

    /** @test */
    public function reauthorize_with_correct_password_unlocks_and_timer_is_preserved()
    {
        $exam = $this->realExam();
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        for ($i = 0; $i < 4; $i++) {
            $this->report($student, $attemptId);
        }
        $expiresBefore = ExamAttempt::findOrFail($attemptId)->expires_at->toIso8601String();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/reauthorize", [
                'password' => 'student-secret',
            ])->assertStatus(200);

        $attempt = ExamAttempt::findOrFail($attemptId);
        $this->assertSame('active', $attempt->attempt_status);
        $this->assertSame($expiresBefore, $attempt->expires_at->toIso8601String(), 'timer must never reset on unlock');
        $this->assertSame(1, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_REAUTHORIZED)->count());

        // After unlock, answers reach the normal validation path (422, not 423).
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/answers", [
                'question_id' => 999999, 'option_id' => null,
            ])->assertStatus(422);
    }

    /** @test */
    public function reauthorize_rejects_wrong_password_and_logs_the_attempt()
    {
        $exam = $this->realExam();
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        for ($i = 0; $i < 4; $i++) {
            $this->report($student, $attemptId);
        }

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/reauthorize", [
                'password' => 'wrong-password',
            ])->assertStatus(422);

        $this->assertSame('locked', ExamAttempt::findOrFail($attemptId)->attempt_status);
        $this->assertTrue(
            ExamAttemptEvent::where('attempt_id', $attemptId)
                ->where('event_type', RealExamEventTypes::ESCALATION_LOCKED)
                ->where('metadata->reauth', 'failed')
                ->exists()
        );
    }

    /** @test */
    public function another_student_cannot_reauthorize_someone_elses_attempt()
    {
        $exam = $this->realExam();
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        for ($i = 0; $i < 4; $i++) {
            $this->report($student, $attemptId);
        }

        $this->actingAs($this->student(), 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/reauthorize", [
                'password' => 'student-secret',
            ])->assertStatus(404);
    }

    /** @test */
    public function auto_submit_takes_precedence_over_locking_when_enabled()
    {
        $exam = $this->realExam(['auto_submit_on_threshold' => true, 'violation_threshold' => 3]);
        $student = $this->student();
        $attemptId = $this->startAttempt($exam, $student);

        for ($i = 0; $i < 4; $i++) {
            $this->report($student, $attemptId);
        }

        $attempt = ExamAttempt::findOrFail($attemptId);
        $this->assertNotSame('locked', $attempt->attempt_status, 'must auto-submit, never lock');
        $this->assertContains($attempt->attempt_status, ['submitted', 'completed', 'graded']);
        $this->assertNotNull($attempt->auto_submitted_at);
        $this->assertSame(0, ExamAttemptEvent::where('attempt_id', $attemptId)
            ->where('event_type', RealExamEventTypes::ESCALATION_LOCKED)->count());
    }

    /** @test */
    public function settings_validation_rejects_inconsistent_thresholds()
    {
        $this->expectException(\InvalidArgumentException::class);

        RealExamSettings::sanitize([
            'escalation_warn_at' => 6,
            'escalation_lock_at' => 3,
        ]);
    }
}
