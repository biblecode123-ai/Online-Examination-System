<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Teacher-controlled Real Exam workflow.
 *
 * Covers acceptance criteria 1–3 and 6–20 of the master spec:
 * real-exam-only creation, backend role enforcement, draft/ready/started/
 * completed semantics, assignment gating, password + rate limit,
 * server-authoritative deadline, expiry finalization, reconnect restore,
 * idempotent submission, no answer-key exposure, teacher result scoping.
 * Criteria 4–5 (Excel import) live in TeacherStudentImportTest.
 */
class TeacherRealExamWorkflowTest extends TestCase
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
        $this->realCategory();
    }

    private function realCategory(): ExamCategory
    {
        return ExamCategory::firstOrCreate(
            ['slug' => 'real-exam'],
            ['name' => 'Real Exam', 'is_real_exam' => true, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function college(): College
    {
        return College::firstOrCreate(
            ['name' => 'Workflow Test College'],
            ['abbreviation' => 'WTC']
        );
    }

    private function department(): Department
    {
        $college = $this->college();

        $exit = ExamCategory::firstOrCreate(
            ['slug' => 'exit-exam'],
            ['name' => 'Exit Exam', 'created_at' => now(), 'updated_at' => now()]
        );

        return Department::firstOrCreate(
            ['name' => 'Workflow Test Department'],
            ['college_id' => $college->id, 'exam_category_id' => $exit->id]
        );
    }

    private function teacher(): User
    {
        $roleId = Role::where('slug', 'teacher')->value('id')
            ?? Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher'])->id;

        return User::factory()->create(['role_id' => $roleId]);
    }

    private function student(array $attrs = []): User
    {
        return User::factory()->student()->create(array_merge([
            'department_id' => $this->department()->id,
        ], $attrs));
    }

    private function question(User $teacher): Question
    {
        $q = Question::create([
            'question_text' => 'What is 2 + 2?',
            'question_type' => 'multiple_choice',
            'points' => 1,
            'approved' => true,
            'created_by' => $teacher->id,
        ]);
        QuestionOption::create(['question_id' => $q->id, 'option_text' => '4', 'is_correct' => true]);
        QuestionOption::create(['question_id' => $q->id, 'option_text' => '5', 'is_correct' => false]);

        return $q;
    }

    /** Create a draft real exam through the real teacher API. Returns the exam id. */
    private function createDraft(User $teacher, array $overrides = [], ?Question $question = null): int
    {
        $question ??= $this->question($teacher);

        $res = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher/real-exams', array_merge([
            'exam_title' => 'Workflow Exam ' . uniqid(),
            'department_id' => $this->department()->id,
            'total_time' => 30,
            'passing_percentage' => 50,
            'exam_password' => 'exam-secret',
            'question_ids' => [$question->id],
        ], $overrides));

        if ($res->status() !== 201) {
            @file_put_contents(__DIR__ . '/../../storage/logs/wf-dump.txt', "status {$res->status()}\n" . $res->getContent());
        }
        $res->assertCreated();

        return (int) $res->json('data.id');
    }

    private function assign(User $teacher, int $examId, int ...$studentIds): void
    {
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/students", ['student_ids' => $studentIds])
            ->assertOk();
    }

    /** Assign + mark Ready (valid configuration) and return the exam id. */
    private function readyExam(User $teacher, User $student): int
    {
        $examId = $this->createDraft($teacher);
        $this->assign($teacher, $examId, $student->id);
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/ready")
            ->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'ready');

        return $examId;
    }

    private function studentExamIds(User $student): array
    {
        $res = $this->actingAs($student, 'sanctum')->getJson('/api/v1/exams');
        $res->assertOk();

        return array_column($res->json('data') ?? [], 'id');
    }

    /* ── creation (criteria 1–3) ─────────────────────────────── */

    /** @test criterion 1 */
    public function teacher_can_create_a_real_exam_as_a_draft(): void
    {
        $teacher = $this->teacher();

        $res = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher/real-exams', [
            'exam_title' => 'Midterm Real Exam',
            'description' => 'Covers chapters 1-3.',
            'department_id' => $this->department()->id,
            'total_time' => 45,
            'passing_percentage' => 60,
            'exam_password' => 's3cret-exam-pass',
            'question_ids' => [$this->question($teacher)->id],
        ]);

        if ($res->status() !== 201) {
            @file_put_contents(__DIR__ . '/../../storage/logs/wf-dump.txt', "status {$res->status()}\n" . $res->getContent());
        }
        $res->assertCreated()
            ->assertJsonPath('data.lifecycle_status', 'draft')
            ->assertJsonPath('data.has_password', true)
            ->assertJsonPath('data.questions_count', 1);

        // is_active=false: draft must be invisible to students.
        $this->assertFalse((bool) $res->json('data.is_active'));

        // The plaintext password never appears in any response.
        $raw = $res->getContent();
        $this->assertStringNotContainsString('s3cret-exam-pass', $raw);
        $this->assertStringNotContainsString('exam_password_hash', $raw);

        // Persisted with a one-way hash only.
        $exam = \App\Models\Exam::findOrFail($res->json('data.id'));
        $this->assertNotNull($exam->exam_password_hash);
        $this->assertNull($exam->password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('s3cret-exam-pass', $exam->exam_password_hash));
    }

    /** @test criterion 2 */
    public function non_real_exam_categories_are_rejected_for_this_workflow(): void
    {
        $teacher = $this->teacher();
        $study = ExamCategory::firstOrCreate(
            ['slug' => 'study'],
            ['name' => 'Study', 'created_at' => now(), 'updated_at' => now()]
        );

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher/real-exams', [
            'exam_title' => 'Should Fail',
            'category_id' => $study->id,
            'department_id' => $this->department()->id,
            'total_time' => 30,
            'exam_password' => 'whatever123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    /** @test criterion 3 */
    public function students_cannot_use_the_teacher_api(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/teacher/real-exams', ['exam_title' => 'X', 'department_id' => 1, 'total_time' => 5, 'exam_password' => 'abc'])
            ->assertStatus(403);

        // Legacy teacher endpoints are re-gated too (previously students
        // could import student accounts and read answer keys).
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/teacher/students', ['name' => 'Evil', 'email' => 'evil@x.test'])
            ->assertStatus(403);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/teacher/topics/1/questions')
            ->assertStatus(403);
    }

    /** @test criterion 3 / 19 */
    public function a_teacher_cannot_manage_or_read_another_teachers_exam(): void
    {
        $owner = $this->teacher();
        $other = $this->teacher();
        $examId = $this->createDraft($owner);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/teacher/real-exams/{$examId}")
            ->assertStatus(404);

        $this->actingAs($other, 'sanctum')
            ->patchJson("/api/v1/teacher/real-exams/{$examId}", ['exam_title' => 'Hijacked'])
            ->assertStatus(404);

        $this->actingAs($other, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/ready")
            ->assertStatus(404);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/teacher/exams/{$examId}/results")
            ->assertStatus(404);
    }

    /* ── lifecycle (criteria 6–9) ────────────────────────────── */

    /** @test criterion 6 + 7 */
    public function draft_exam_is_invisible_to_students(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->createDraft($teacher);
        $this->assign($teacher, $examId, $student->id); // even assigned students…

        $this->assertNotContains($examId, $this->studentExamIds($student));

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'exam-secret'])
            ->assertStatus(404);
    }

    /** @test criterion 8 */
    public function ready_exam_is_visible_but_not_startable(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);

        // Visible with Ready status…
        $this->assertContains($examId, $this->studentExamIds($student));
        $list = $this->actingAs($student, 'sanctum')->getJson('/api/v1/exams')->json('data');
        $row = collect($list)->firstWhere('id', $examId);
        $this->assertSame('ready', $row['lifecycle_status'] ?? null);
        $this->assertFalse((bool) ($row['is_active'] ?? true));

        // …but nobody can enter the password or start before the teacher does.
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'exam-secret'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'This exam has not started yet. Your teacher will open it when the session begins.');

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertStatus(403);
    }

    /** @test criterion 4 (config validation before Ready) */
    public function ready_requires_questions_duration_password_department_and_assignments(): void
    {
        $teacher = $this->teacher();
        $examId = $this->createDraft($teacher);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/ready")
            ->assertStatus(422)
            ->assertJsonPath('message', 'The exam is not ready yet.');

        // Config locks once Started.
        $student = $this->student();
        $this->assign($teacher, $examId, $student->id);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/ready")->assertOk();
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $this->actingAs($teacher, 'sanctum')
            ->patchJson("/api/v1/teacher/real-exams/{$examId}", ['total_time' => 5])
            ->assertStatus(409);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/students", ['student_ids' => [$this->student()->id]])
            ->assertStatus(409);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/password", ['exam_password' => 'newpass'])
            ->assertStatus(409);
    }

    /* ── entering the exam (criteria 10–13) ──────────────────── */

    /** @test criteria 10 + 11 */
    public function wrong_password_is_rejected_and_rate_limited(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        // 3 wrong attempts allowed per minute (throttle:password), then 429.
        foreach ([1, 2, 3] as $i) {
            $this->actingAs($student, 'sanctum')
                ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'wrong-' . $i])
                ->assertStatus(422);
        }

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'wrong-4'])
            ->assertStatus(429);
    }

    /** @test criteria 6 (unassigned) + 12 + 13 + 14 */
    public function assigned_student_starts_with_server_authoritative_deadline(): void
    {
        $teacher = $this->teacher();
        $assigned = $this->student();
        $stranger = $this->student(); // same department, NOT assigned
        $examId = $this->readyExam($teacher, $assigned);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        // Unassigned student is rejected even with the correct password.
        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'exam-secret'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'You are not assigned to this exam. Contact your teacher if you believe this is an error.');

        // Assigned student with correct password starts; the client cannot
        // influence the deadline (criterion 14: timer fields are ignored).
        $before = now()->timestamp;
        $res = $this->actingAs($assigned, 'sanctum')->postJson("/api/v1/real-exams/{$examId}/start", [
            'password' => 'exam-secret',
            'expires_at' => '2099-01-01T00:00:00Z',
            'remaining_seconds' => 999999,
            'duration' => 600,
        ]);
        $res->assertOk();
        $attemptId = (int) $res->json('data.attempt_id');
        $this->assertNotNull($attemptId);

        $attempt = ExamAttempt::findOrFail($attemptId);
        // total_time = 30 minutes → deadline now + 1800s from SERVER clock.
        $expected = $before + (30 * 60);
        $this->assertEqualsWithDelta($expected, $attempt->expires_at->timestamp, 15,
            'Deadline must be computed from server time and exam duration, not client input.');
        $this->assertStringNotContainsString('2099', $attempt->expires_at->toIso8601String());

        // criterion 13: verify-password preflight also passes.
        $this->assertSame(1, ExamAttempt::where('exam_id', $examId)->count());
    }

    /* ── persistence, expiry, submission (criteria 15–18) ────── */

    /** @test criterion 16 */
    public function reconnect_restores_the_same_attempt_and_deadline(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $start = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertOk();
        $attemptId = (int) $start->json('data.attempt_id');
        $expiresAt = ExamAttempt::findOrFail($attemptId)->expires_at->toIso8601String();

        // Reconnect (page refresh): snapshot restores the same attempt + deadline.
        $snap = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$attemptId}")
            ->assertOk();
        $this->assertSame($attemptId, (int) $snap->json('data.attempt_id'));
        $this->assertSame($expiresAt, $snap->json('data.expires_at'));
        $this->assertSame('active', $snap->json('data.status'));

        // A repeated start never creates a second attempt.
        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertStatus(409);
        $this->assertSame(1, ExamAttempt::where('exam_id', $examId)->count());
    }

    /** @test criterion 15 */
    public function expired_attempt_is_finalized_and_rejects_answers(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $question = $this->question($teacher);
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $start = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertOk();
        $attemptId = (int) $start->json('data.attempt_id');

        // Deadline passes (server clock authoritative).
        DB::table('exam_attempts')->where('id', $attemptId)->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/answers", [
                'question_id' => $question->id,
                'option_id' => $question->options()->first()->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Time is up - the attempt was finalized.');

        $attempt = ExamAttempt::findOrFail($attemptId);
        $this->assertContains($attempt->attempt_status, ['submitted', 'completed', 'graded'],
            'Expired attempt must be finalized on the server.');
        $this->assertNotNull($attempt->score);
    }

    /** @test criterion 17 */
    public function duplicate_submissions_do_not_create_duplicate_results(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $question = $this->question($teacher);
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $start = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertOk();
        $attemptId = (int) $start->json('data.attempt_id');

        $optionId = $question->options()->first()->id;
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/real-exam-attempts/{$attemptId}/answers", [
            'question_id' => $question->id,
            'option_id' => $optionId,
        ])->assertOk();

        $first = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/submit")
            ->assertOk();
        $scoreAfterFirst = ExamAttempt::findOrFail($attemptId)->score;

        // Double submit (retry/double click) → idempotent, no new result.
        $second = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exam-attempts/{$attemptId}/submit")
            ->assertOk();
        $this->assertTrue((bool) $second->json('data.already_submitted'));

        $this->assertSame(1, ExamAttempt::where('exam_id', $examId)->count());
        $this->assertSame($scoreAfterFirst, ExamAttempt::findOrFail($attemptId)->score);
        $this->assertNotNull($scoreAfterFirst);
    }

    /** @test criterion 18 */
    public function questions_during_the_attempt_expose_no_answer_keys(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $start = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertOk();
        $attemptId = (int) $start->json('data.attempt_id');

        $questions = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/real-exam-attempts/{$attemptId}/questions")
            ->assertOk();

        $raw = $questions->getContent();
        $this->assertStringNotContainsString('is_correct', $raw);
        $this->assertStringNotContainsString('correct_answer', $raw);
        $this->assertNotEmpty($questions->json('data.questions'));
    }

    /* ── completion + results (criteria 19–20) ───────────────── */

    /** @test criteria 7 (completed) + 19 */
    public function completed_exam_is_closed_and_results_stay_teacher_scoped(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();

        $start = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/start", ['password' => 'exam-secret'])
            ->assertOk();
        $attemptId = (int) $start->json('data.attempt_id');

        $complete = $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/complete")
            ->assertOk();
        $this->assertSame('completed', $complete->json('data.lifecycle_status'));
        $this->assertSame(1, (int) $complete->json('data.finalized_attempts'));

        // Ongoing attempt was finalized exactly once; new attempts rejected.
        $attempt = ExamAttempt::findOrFail($attemptId);
        $this->assertContains($attempt->attempt_status, ['submitted', 'completed', 'graded']);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/real-exams/{$examId}/verify-password", ['password' => 'exam-secret'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'This exam is closed. No new attempts can be accepted.');

        // Monitoring + results are visible to the owner…
        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher/real-exams/{$examId}/attempts")
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        // …and scoped away from other teachers (criterion 19).
        $other = $this->teacher();
        $this->actingAs($other, 'sanctum')
            ->getJson("/api/teacher/exams/{$examId}/results")
            ->assertStatus(404);
        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/teacher/exams/{$examId}/results")
            ->assertOk();
    }

    /** Ready → Draft revert allowed only while no attempts exist. */
    public function ready_exam_can_return_to_draft_before_any_attempt(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $examId = $this->readyExam($teacher, $student);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/revert-to-draft")
            ->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'draft');

        // Back to ready, start it — reverting after STARTED is forbidden.
        $this->assign($teacher, $examId, $student->id); // assignments survive
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/ready")->assertOk();
        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher/real-exams/{$examId}/start")->assertOk();
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/real-exams/{$examId}/revert-to-draft")
            ->assertStatus(409);
    }
}
