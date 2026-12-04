<?php

namespace Tests\Feature;

use Tests\Feature\Quiz\QuizTestCase;
use App\Models\ExamAttempt;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class PassMarkSnapshotTest extends QuizTestCase
{
    use SkipsOnSqliteForeignKeys;

    public function test_pass_mark_and_passed_are_snapshotted_at_submission(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, ['passing_percentage' => 70]);
        $q1 = $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $attemptId = $this->asUser($user)->startQuiz($quiz);

        // Submit with answer that gets 100% score (10 points / 10 max points = 100%)
        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => $this->answersFor([$q1], $quiz),
        ])->assertOk();

        $attempt = ExamAttempt::find($attemptId);
        $this->assertEquals(70, $attempt->pass_mark);
        $this->assertTrue((bool)$attempt->passed);
        $this->assertEquals(100.0, (float)$attempt->score);

        // Now change exam passing percentage to 100%
        $quiz->update(['passing_percentage' => 100]);

        // Attempt should retain snapshotted pass_mark (70) and passed (true)
        $attempt->refresh();
        $this->assertEquals(70, $attempt->pass_mark);
        $this->assertTrue($attempt->getEffectivePassed());
    }

    public function test_legacy_attempt_without_snapshot_falls_back_gracefully(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category, ['passing_percentage' => 60]);
        $user = $this->makeStudent();

        // Create legacy attempt with score 50 and null pass_mark/passed
        $attempt = ExamAttempt::create([
            'user_id' => $user->id,
            'exam_id' => $quiz->id,
            'status' => 'completed',
            'score' => 50.00,
            'pass_mark' => null,
            'passed' => null,
            'total_questions' => 1,
        ]);

        // Score 50 < passing_percentage 60 -> should be false
        $this->assertFalse($attempt->getEffectivePassed());
        $this->assertEquals(60.0, $attempt->getEffectivePassMark());

        // Update exam passing percentage to 40 -> 50 >= 40 -> should be true
        $quiz->update(['passing_percentage' => 40]);
        $this->assertTrue($attempt->getEffectivePassed());
        $this->assertEquals(40.0, $attempt->getEffectivePassMark());
    }
}
