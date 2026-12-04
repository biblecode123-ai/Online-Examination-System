<?php

namespace Tests\Feature\Quiz;

use App\Models\XpAward;

class QuizScoringSecurityTest extends QuizTestCase
{
    public function test_start_payload_never_leaks_answer_keys(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $response = $this->asUser($user)->postJson("/api/v1/quizzes/{$quiz->id}/start")->assertOk();

        $response->assertJsonMissingPath('questions.0.is_correct');
        $response->assertJsonMissingPath('questions.0.answer');
        $response->assertJsonMissingPath('questions.0.explanation');
        $response->assertJsonMissingPath('questions.0.options.0.is_correct');
        $response->assertJsonPath('questions.0.points', 10);
        $response->assertJsonCount(4, 'questions.0.options');
    }

    public function test_correct_answers_award_database_points(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q1 = $this->addQuestion($quiz, 5);
        $q2 = $this->addQuestion($quiz, 10);
        $q3 = $this->addQuestion($quiz, 20);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        $response = $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => $this->answersFor([$q1, $q2, $q3]),
        ]);

        // exam_attempts.score is decimal(8,2); Laravel 9 serializes 100.0
        // as 100, so compare numerically instead of by JSON type.
        $response->assertOk()
            ->assertJsonPath('data.question_xp', 35)
            ->assertJsonPath('data.correct_answers', 3)
            ->assertJsonPath('data.total_questions', 3);
        $this->assertSame(100.0, (float) $response->json('data.score'));

        $this->assertDatabaseCount('xp_awards', 3);
        $this->assertEquals(35, XpAward::where('user_id', $user->id)->sum('xp_amount'));
    }

    public function test_wrong_answers_award_zero_points(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q1 = $this->addQuestion($quiz, 5);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        $wrong = $q1->questionOptions()->where('is_correct', false)->first();

        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => [['question_id' => $q1->id, 'selected_option_id' => $wrong->id]],
        ])->assertOk()
            ->assertJsonPath('data.question_xp', 0);

        $this->assertDatabaseCount('xp_awards', 0);
    }

    public function test_submitted_points_are_ignored(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q1 = $this->addQuestion($quiz, 7);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        $correct = $q1->questionOptions()->where('is_correct', true)->first();

        // Malicious client tries to inflate the point value.
        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => [['question_id' => $q1->id, 'selected_option_id' => $correct->id, 'points' => 9999]],
        ])->assertOk()
            ->assertJsonPath('data.question_xp', 7);
    }

    public function test_answer_for_question_outside_quiz_is_ignored(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q1 = $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        $otherQuiz = $this->makeQuiz($category, ['exam_title' => 'Other Quiz']);
        $foreign = $this->addQuestion($otherQuiz, 10);
        $correctForeign = $foreign->questionOptions()->where('is_correct', true)->first();

        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => [['question_id' => $foreign->id, 'selected_option_id' => $correctForeign->id]],
        ])->assertOk()
            ->assertJsonPath('data.question_xp', 0);
    }
}
