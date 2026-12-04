<?php

namespace Tests\Feature\Quiz;

use App\Models\ExamCategory;

class QuizAvailabilityApiTest extends QuizTestCase
{
    public function test_cannot_start_quiz_before_active_from(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, [
            'active_from' => now()->addDay(),
            'active_until' => now()->addDays(2),
        ]);
        $user = $this->makeStudent();

        $this->asUser($user)->postJson("/api/v1/quizzes/{$quiz->id}/start")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'QUIZ_NOT_STARTED');
    }

    public function test_cannot_start_quiz_after_active_until(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, [
            'active_from' => now()->subDays(2),
            'active_until' => now()->subDay(),
        ]);
        $user = $this->makeStudent();

        $this->asUser($user)->postJson("/api/v1/quizzes/{$quiz->id}/start")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'QUIZ_EXPIRED');
    }

    public function test_can_start_quiz_within_window(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $this->asUser($user)->postJson("/api/v1/quizzes/{$quiz->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('attempt.exam_id', $quiz->id)
            ->assertJsonCount(1, 'questions');
    }

    public function test_non_quiz_exam_cannot_be_started_through_quiz_api(): void
    {
        $category = ExamCategory::create(['name' => 'Entrance', 'slug' => 'entrance']);
        $exam = $this->makeQuiz($category);
        $user = $this->makeStudent();

        $this->asUser($user)->postJson("/api/v1/quizzes/{$exam->id}/start")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'NOT_A_QUIZ');
    }

    public function test_list_exposes_availability_statuses(): void
    {
        $category = $this->quizCategory();
        $this->makeQuiz($category, ['exam_title' => 'Active Quiz']);
        $this->makeQuiz($category, [
            'exam_title' => 'Upcoming Quiz',
            'active_from' => now()->addDay(),
            'active_until' => now()->addDays(2),
        ]);
        $this->makeQuiz($category, [
            'exam_title' => 'Expired Quiz',
            'active_from' => now()->subDays(2),
            'active_until' => now()->subDay(),
        ]);
        $user = $this->makeStudent();

        $this->asUser($user)->getJson('/api/v1/quizzes')
            ->assertOk()
            ->assertJsonFragment(['availability' => 'active'])
            ->assertJsonFragment(['availability' => 'upcoming'])
            ->assertJsonFragment(['availability' => 'expired']);
    }
}
