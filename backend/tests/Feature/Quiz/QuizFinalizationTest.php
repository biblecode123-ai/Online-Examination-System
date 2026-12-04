<?php

namespace Tests\Feature\Quiz;

use App\Models\ExamAttempt;
use Illuminate\Support\Facades\Artisan;

class QuizFinalizationTest extends QuizTestCase
{
    public function test_manual_submit_finalizes_and_is_idempotent(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q1 = $this->addQuestion($quiz, 10);
        $q2 = $this->addQuestion($quiz, 5);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        $first = $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => $this->answersFor([$q1, $q2]),
        ])->assertOk();

        $first->assertJsonPath('data.attempt_id', $attemptId);
        $first->assertJsonPath('data.auto_submitted', false);

        $this->assertDatabaseCount('xp_awards', 2);

        // Duplicate submit must NOT re-score or re-award.
        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => $this->answersFor([$q1, $q2]),
        ])->assertOk()
            ->assertJsonPath('data.attempt_id', $attemptId);

        $this->assertDatabaseCount('xp_awards', 2);
        $this->assertDatabaseHas('exam_attempts', ['id' => $attemptId, 'status' => 'completed']);

        // Result endpoint returns the same reconstructed result.
        $this->getJson("/api/v1/quizzes/attempts/{$attemptId}/result")
            ->assertOk()
            ->assertJsonPath('data.question_xp', 15);
    }

    public function test_submission_after_time_expiry_auto_finalizes(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, ['total_time' => 60]); // 1 minute
        $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        // Attempt started an hour ago — definitely expired server-side.
        $attempt = ExamAttempt::create([
            'user_id' => $user->id,
            'exam_id' => $quiz->id,
            'source' => 'quiz',
            'start_time' => now()->subHour(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => 1,
            'time_taken' => 0,
        ]);

        $this->asUser($user)->postJson("/api/v1/quizzes/attempts/{$attempt->id}/submit", [
            'answers' => [],
        ])->assertOk()
            ->assertJsonPath('data.time_expired', true)
            ->assertJsonPath('data.auto_submitted', true)
            ->assertJsonPath('data.question_xp', 0);

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'completed',
            'time_expired' => true,
        ]);

        // Participation is recorded even with zero correct answers.
        $this->assertDatabaseHas('streaks', ['user_id' => $user->id, 'current_streak' => 1]);
    }

    public function test_resume_endpoint_finalizes_expired_attempt(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, ['total_time' => 60]);
        $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $attempt = ExamAttempt::create([
            'user_id' => $user->id,
            'exam_id' => $quiz->id,
            'source' => 'quiz',
            'start_time' => now()->subHour(),
            'status' => 'in_progress',
            'attempt_status' => 'active',
            'total_questions' => 1,
            'time_taken' => 0,
        ]);

        $this->asUser($user)->getJson("/api/v1/quizzes/attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('data.time_expired', true);

        $this->assertDatabaseHas('exam_attempts', ['id' => $attempt->id, 'status' => 'completed']);
    }

    public function test_scheduler_finalizes_expired_attempts(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, ['total_time' => 60]);
        $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $attempt = ExamAttempt::create([
            'user_id' => $user->id,
            'exam_id' => $quiz->id,
            'source' => 'quiz',
            'start_time' => now()->subHour(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => 1,
            'time_taken' => 0,
        ]);

        Artisan::call('quiz:expire-attempts');

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'completed',
            'time_expired' => true,
        ]);
        $this->assertDatabaseHas('streaks', ['user_id' => $user->id, 'current_streak' => 1]);
    }
}
