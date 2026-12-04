<?php

namespace Tests\Feature\Telegram;

use App\Models\Course;
use App\Models\Department;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\TelegramDailyPost;
use App\Models\TelegramDailyPostQuestion;
use App\Services\Telegram\DailyQuestionSelectionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Telegram\Concerns\SeedsReferenceData;
use Tests\TestCase;

/**
 * Workflow A — Daily Department Quiz question selection.
 *
 * Locks in: department isolation via the course_department pivot (the only
 * course -> department link in the schema), eligibility (approved only),
 * count configuration 3-5, recency-scoped duplicate avoidance, small-pool
 * fallback, and cross-department history isolation.
 *
 * Runs on the project's fast path: BI_SKIP_MIGRATE=1 wraps each test in a
 * transaction against a pre-migrated DB and rolls it back — the restored
 * dev database is never modified.
 */
class DailyQuestionSelectionTest extends TestCase
{
    use SeedsReferenceData;

    protected function refreshDatabase(): void
    {
        if (env('BI_SKIP_MIGRATE')) {
            $db = $this->app->make('db');
            $db->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(fn () => $db->connection()->rollBack());
            return;
        }
        parent::refreshDatabase();
    }

    protected Department $department;
    protected Department $otherDepartment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $this->department = Department::factory()->create();
        $this->otherDepartment = Department::factory()->create();
    }

    /** Question -> topic -> chapter -> course -> pivot -> department. */
    protected function makeQuestion(bool $approved = true, ?Department $department = null): Question
    {
        $department ??= $this->department;

        // No Course/Chapter factories exist in this project — create directly.
        $course = Course::create(['code' => 'C'.uniqid(), 'name' => 'Course '.uniqid(), 'is_active' => true]);
        DB::table('course_department')->insert([
            'course_id' => $course->id,
            'department_id' => $department->id,
        ]);

        $chapter = \App\Models\Chapter::create([
            'course_id' => $course->id, 'name' => 'Chapter '.uniqid(), 'order_index' => 1,
        ]);
        $topic = \App\Models\Topic::create(['topic_name' => 'Topic '.uniqid(), 'chapter_id' => $chapter->id]);

        $question = Question::factory()->create(['topic_id' => $topic->id, 'approved' => $approved]);
        QuestionOption::factory()->count(4)->create(['question_id' => $question->id]);

        return $question;
    }

    protected function seedHistory(Department $department, array $questionIds, Carbon $sentAt): TelegramDailyPost
    {
        $setting = \App\Models\DepartmentTelegramSetting::create([
            'department_id' => $department->id,
            'chat_id' => '-100-history-'.uniqid(),
        ]);

        $post = TelegramDailyPost::create([
            'department_id' => $department->id,
            'telegram_setting_id' => $setting->id,
            'chat_id' => $setting->chat_id,
            'scheduled_for' => $sentAt,
            'scheduled_date' => $sentAt->toDateString(),
            'status' => 'sent',
            'question_count' => count($questionIds),
        ]);

        foreach (array_values($questionIds) as $i => $qid) {
            TelegramDailyPostQuestion::create([
                'telegram_daily_post_id' => $post->id,
                'question_id' => $qid,
                'question_order' => $i + 1,
            ]);
        }

        return $post;
    }

    /** @test */
    public function selects_only_approved_questions_of_the_department(): void
    {
        $approved = $this->makeQuestion(true);
        $this->makeQuestion(false); // unapproved, same department
        $this->makeQuestion(true, $this->otherDepartment); // other department via pivot

        $selected = app(DailyQuestionSelectionService::class)->selectQuestions($this->department, 5);

        $this->assertCount(1, $selected);
        $this->assertSame($approved->id, $selected->first()->id);
    }

    /** @test */
    public function respects_configured_count_between_three_and_five(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->makeQuestion();
        }

        $service = app(DailyQuestionSelectionService::class);

        $this->assertCount(3, $service->selectQuestions($this->department, 3));
        $this->assertCount(4, $service->selectQuestions($this->department, 4));
        $this->assertCount(5, $service->selectQuestions($this->department, 5));
    }

    /** @test */
    public function avoids_recently_sent_questions(): void
    {
        $recent = $this->makeQuestion();
        $freshA = $this->makeQuestion();
        $freshB = $this->makeQuestion();

        $this->seedHistory($this->department, [$recent->id], Carbon::now()->subDay());

        // Request exactly the fresh-pool size: exclusion must hold because the
        // small-pool fallback is NOT triggered (2 fresh available, 2 asked).
        $selected = app(DailyQuestionSelectionService::class)->selectQuestions($this->department, 2);

        $this->assertNotContains($recent->id, $selected->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$freshA->id, $freshB->id], $selected->pluck('id')->all());
    }

    /** @test */
    public function old_history_outside_the_recency_window_is_reusable(): void
    {
        $old = $this->makeQuestion();
        // The only question was sent 30 days ago — outside the 7-day window.
        $this->seedHistory($this->department, [$old->id], Carbon::now()->subDays(30));

        $selected = app(DailyQuestionSelectionService::class)->selectQuestions($this->department, 5);

        $this->assertContains($old->id, $selected->pluck('id')->all());
    }

    /** @test */
    public function small_pool_falls_back_to_recently_sent_questions(): void
    {
        $only = $this->makeQuestion();
        $this->seedHistory($this->department, [$only->id], Carbon::now()->subDay());

        // The fresh pool is empty; the fallback must reuse the sent question
        // rather than returning nothing.
        $selected = app(DailyQuestionSelectionService::class)->selectQuestions($this->department, 5);

        $this->assertContains($only->id, $selected->pluck('id')->all());
    }

    /** @test */
    public function one_departments_history_never_affects_another_departments_selection(): void
    {
        // Department A sent its own question yesterday.
        $deptAQuestion = $this->makeQuestion();
        $this->seedHistory($this->department, [$deptAQuestion->id], Carbon::now()->subDay());

        // Department B has its own question and no history — its selection
        // must be completely unaffected by department A's history.
        $deptBQuestion = $this->makeQuestion(true, $this->otherDepartment);

        $selected = app(DailyQuestionSelectionService::class)->selectQuestions($this->otherDepartment, 5);

        $this->assertContains($deptBQuestion->id, $selected->pluck('id')->all());
        $this->assertNotContains($deptAQuestion->id, $selected->pluck('id')->all());
    }
}
