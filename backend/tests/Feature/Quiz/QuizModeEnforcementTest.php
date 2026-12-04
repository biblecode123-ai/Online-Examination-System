<?php

namespace Tests\Feature\Quiz;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Role;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * Server-side category rules (spec §3/§4/§24/§27/§34):
 *  - Quiz exams accept ONLY Gaming Mode in allowed_modes
 *  - Real Exam categories accept ONLY Real Exam Mode
 *  - Category conversions that would invalidate attempt history are blocked
 *  - Repeated/concurrent quiz starts create exactly one attempt
 */
class QuizModeEnforcementTest extends QuizTestCase
{
    private function userWithRole(string $slug): User
    {
        $role = Role::firstOrCreate(
            ['slug' => $slug],
            ['name' => ucfirst($slug), 'description' => ucfirst($slug)]
        );

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function categoryIdBySlug(string $slug): int
    {
        return ExamCategory::where('slug', $slug)->value('id')
            ?? ExamCategory::create(['name' => ucfirst($slug), 'slug' => $slug, 'is_real_exam' => false])->id;
    }

    public function test_quiz_exam_rejects_non_gaming_allowed_modes_on_create(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'), ['*']);
        $quizCategoryId = $this->categoryIdBySlug('quiz');

        $this->postJson('/api/v1/exams', [
            'exam_title' => 'Anatomy Quiz',
            'category_id' => $quizCategoryId,
            'total_time' => 600,
            'allowed_modes' => ['test', 'study'],
        ])->assertStatus(422);

        $this->assertDatabaseMissing('exams', ['exam_title' => 'Anatomy Quiz']);
    }

    public function test_quiz_exam_accepts_gaming_mode(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'), ['*']);
        $quizCategoryId = $this->categoryIdBySlug('quiz');

        $response = $this->postJson('/api/v1/exams', [
            'exam_title' => 'Pharmacology Quiz',
            'category_id' => $quizCategoryId,
            'total_time' => 600,
            'allowed_modes' => ['gaming'],
        ]);

        $response->assertStatus(201);
        $examId = $response->json('data.id') ?? $response->json('id');
        $this->assertDatabaseHas('exams', ['id' => $examId, 'exam_title' => 'Pharmacology Quiz']);
    }

    public function test_real_exam_category_rejects_gaming_mode(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'), ['*']);
        $realCategoryId = $this->categoryIdBySlug('real-exam');

        $this->postJson('/api/v1/exams', [
            'exam_title' => 'Final Real Exam',
            'category_id' => $realCategoryId,
            'total_time' => 600,
            'password' => 'secret123',
            'allowed_modes' => ['gaming'],
        ])->assertStatus(422);
    }

    public function test_converting_category_with_attempts_is_blocked(): void
    {
        $admin = $this->userWithRole('admin');
        Sanctum::actingAs($admin, ['*']);

        $quizCategoryId = $this->categoryIdBySlug('quiz');
        $exitCategoryId = $this->categoryIdBySlug('exit-exam');

        $exam = Exam::create([
            'exam_title' => 'History Quiz',
            'category_id' => $quizCategoryId,
            'total_time' => 600,
            'created_by' => $admin->id,
            'is_active' => true,
            'audience' => 'public',
        ]);

        ExamAttempt::create([
            'user_id' => $admin->id,
            'exam_id' => $exam->id,
            'start_time' => now(),
            'status' => 'completed',
            'total_questions' => 1,
            'time_taken' => 60,
        ]);

        $this->putJson("/api/v1/exams/{$exam->id}", [
            'category_id' => $exitCategoryId,
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'CATEGORY_CONVERSION_BLOCKED');

        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'category_id' => $quizCategoryId]);
    }

    public function test_repeated_quiz_start_creates_only_one_attempt(): void
    {
        $student = $this->userWithRole('student');
        Sanctum::actingAs($student, ['*']);

        $exam = $this->makeQuiz($this->quizCategory());

        $question = Question::create([
            'question_text' => 'Q?',
            'question_type' => 'multiple_choice',
            'approved' => true,
            'points' => 5,
            'created_by' => $student->id,
        ]);
        ExamQuestion::create([
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'order_number' => 1,
            'points' => 5,
        ]);

        foreach (range(1, 4) as $i) {
            $this->postJson("/api/v1/quizzes/{$exam->id}/start");
        }

        $attemptCount = ExamAttempt::where('user_id', $student->id)
            ->where('exam_id', $exam->id)
            ->count();
        $this->assertSame(1, $attemptCount, 'Repeated starts must produce exactly one attempt.');
    }

    /**
     * DB-level backstop (defense-in-depth): even bypassing the service's
     * checks entirely, the single-quiz-attempt unique index rejects a second
     * LIVE quiz attempt for the same user+exam, while non-quiz attempts
     * (retakes on normal exams) remain allowed.
     */
    public function test_database_rejects_second_live_quiz_attempt(): void
    {
        $student = $this->userWithRole('student');
        $exam = $this->makeQuiz($this->quizCategory());

        ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'source' => 'quiz',
            'start_time' => now(),
            'status' => 'completed',
            'attempt_status' => 'active',
            'total_questions' => 1,
            'time_taken' => 30,
        ]);

        try {
            ExamAttempt::create([
                'user_id' => $student->id,
                'exam_id' => $exam->id,
                'source' => 'quiz',
                'start_time' => now(),
                'status' => 'started',
                'attempt_status' => 'active',
                'total_questions' => 1,
                'time_taken' => 0,
            ]);
            $this->fail('A second live quiz attempt must be rejected at the database level.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('23000', $e->getPrevious()?->errorInfo[0]);
        }

        // Non-quiz attempts for the same user+exam are NOT constrained —
        // normal exams allow retakes.
        ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'source' => 'test',
            'start_time' => now(),
            'status' => 'completed',
            'attempt_status' => 'active',
            'total_questions' => 1,
            'time_taken' => 45,
        ]);

        $this->assertSame(2, ExamAttempt::where('user_id', $student->id)->where('exam_id', $exam->id)->count());
    }
}
