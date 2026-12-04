<?php

namespace Tests\Feature\Quiz;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class QuizTestCase extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated test DB. Fixtures
        // are transaction-isolated and rolled back on teardown. Mirrors the
        // override used by the other long-migration suites.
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
        }
    }

    protected function quizCategory(): ExamCategory
    {
        return ExamCategory::create([
            'name' => 'Quiz',
            'slug' => ExamCategory::QUIZ_SLUG,
            'is_real_exam' => false,
        ]);
    }

    protected function makeQuiz(ExamCategory $category, array $overrides = []): Exam
    {
        return Exam::create(array_merge([
            'exam_title' => 'Solar System Challenge',
            'category_id' => $category->id,
            'total_time' => 600, // seconds (10 minutes)
            'created_by' => User::factory()->create()->id,
            'is_active' => true,
            'audience' => 'public',
            'active_from' => now()->subDay(),
            'active_until' => now()->addDay(),
        ], $overrides));
    }

    /**
     * Add a multiple-choice question to the quiz. $points is written both to
     * the question and to the exam_questions pivot (the pivot is what the
     * authoritative scoring pipeline reads).
     */
    protected function addQuestion(Exam $exam, int $points = 10, array $options = [['A', true], ['B', false], ['C', false], ['D', false]]): Question
    {
        $question = Question::create([
            'question_text' => 'Sample question '.uniqid(),
            'question_type' => 'multiple_choice',
            'approved' => true,
            'points' => $points,
            'created_by' => User::factory()->create()->id,
        ]);

        ExamQuestion::create([
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'order_number' => $exam->questions()->count() + 1,
            'points' => $points,
        ]);

        foreach ($options as [$label, $correct]) {
            QuestionOption::create([
                'question_id' => $question->id,
                'option_label' => $label,
                'option_text' => 'Option '.$label,
                'is_correct' => $correct,
            ]);
        }

        return $question;
    }

    protected function makeStudent(): User
    {
        return User::factory()->create();
    }

    protected function asUser(?User $user): static
    {
        if ($user) {
            Sanctum::actingAs($user, ['*']);
        }

        return $this;
    }

    /** Build the correct-answer payload for the given questions. */
    protected function answersFor(array $questions): array
    {
        return collect($questions)->map(function ($question) {
            $correct = $question->questionOptions()->where('is_correct', true)->first();

            return ['question_id' => $question->id, 'selected_option_id' => $correct->id];
        })->values()->all();
    }

    protected function startQuiz(Exam $quiz): int
    {
        return $this->postJson("/api/v1/quizzes/{$quiz->id}/start")
            ->assertOk()
            ->json('attempt.id');
    }
}
