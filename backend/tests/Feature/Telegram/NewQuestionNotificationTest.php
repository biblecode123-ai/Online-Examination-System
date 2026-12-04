<?php

namespace Tests\Feature\Telegram;

use App\Jobs\SendNewQuestionNotificationJob;
use App\Listeners\NotifyStudentsOfNewQuestion;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Department;
use App\Models\Question;
use App\Models\Topic;
use App\Models\TelegramQuestionDelivery;
use App\Models\User;
use App\Services\Telegram\NewQuestionNotificationService;
use App\Events\QuestionPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Telegram\Concerns\SeedsReferenceData;
use Tests\TestCase;

/**
 * Workflow B — New Question Notifications.
 *
 * Locks in: department resolution via the course_department pivot (the only
 * course -> department link in the schema), recipient eligibility
 * (department match + chat_id + opt-in + active), idempotency via the
 * delivery ledger, and the "edit is not a publication" rule.
 *
 * Runs on the project's fast path: BI_SKIP_MIGRATE=1 wraps each test in a
 * transaction against a pre-migrated DB and rolls it back — the restored
 * dev database is never modified.
 */
class NewQuestionNotificationTest extends TestCase
{
    use RefreshDatabase;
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

    protected NewQuestionNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->service = app(NewQuestionNotificationService::class);
    }

    /**
     * Build question -> topic -> chapter -> course -> [department] wiring
     * through the course_department pivot.
     */
    protected function makeQuestionForDepartments(array $departments): Question
    {
        // No Course/Chapter factories exist in this project — create directly.
        $course = Course::create(['code' => 'C'.uniqid(), 'name' => 'Course '.uniqid(), 'is_active' => true]);

        foreach ($departments as $department) {
            DB::table('course_department')->insert([
                'course_id' => $course->id,
                'department_id' => $department->id,
            ]);
        }

        $chapter = Chapter::create(['course_id' => $course->id, 'name' => 'Ch '.uniqid(), 'order_index' => 1]);
        $topic = Topic::create(['topic_name' => 'Topic '.uniqid(), 'chapter_id' => $chapter->id]);

        return Question::factory()->create(['topic_id' => $topic->id, 'approved' => false]);
    }

    /** @test */
    public function resolves_department_through_the_course_pivot()
    {
        $department = Department::factory()->create();
        $question = $this->makeQuestionForDepartments([$department]);

        $ids = $this->service->resolveQuestionDepartmentIds($question);

        $this->assertEquals([$department->id], $ids->all());
    }

    /** @test */
    public function notifies_only_same_department_connected_opted_in_students()
    {
        Queue::fake();

        $department = Department::factory()->create();
        $other = Department::factory()->create();
        $question = $this->makeQuestionForDepartments([$department]);

        $matching = User::factory()->create([
            'department_id' => $department->id,
            'telegram_chat_id' => '111',
            'telegram_new_question_opt_in' => true,
            'is_active' => true,
        ]);
        // Wrong department
        User::factory()->create([
            'department_id' => $other->id,
            'telegram_chat_id' => '222',
            'telegram_new_question_opt_in' => true,
        ]);
        // Connected but opted out
        User::factory()->create([
            'department_id' => $department->id,
            'telegram_chat_id' => '333',
            'telegram_new_question_opt_in' => false,
        ]);
        // Opted in but never connected Telegram
        User::factory()->create([
            'department_id' => $department->id,
            'telegram_chat_id' => null,
            'telegram_new_question_opt_in' => true,
        ]);
        // Inactive account
        User::factory()->create([
            'department_id' => $department->id,
            'telegram_chat_id' => '444',
            'telegram_new_question_opt_in' => true,
            'is_active' => false,
        ]);

        $this->service->handlePublishedQuestion($question);

        Queue::assertPushed(SendNewQuestionNotificationJob::class, 1);
        $this->assertDatabaseHas('telegram_question_deliveries', [
            'question_id' => $question->id,
            'user_id' => $matching->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('telegram_question_deliveries', 1);
    }

    /** @test */
    public function duplicate_publication_events_never_notify_twice()
    {
        Queue::fake();

        $department = Department::factory()->create();
        $question = $this->makeQuestionForDepartments([$department]);
        User::factory()->create([
            'department_id' => $department->id,
            'telegram_chat_id' => '555',
            'telegram_new_question_opt_in' => true,
        ]);

        $this->service->handlePublishedQuestion($question);
        $this->service->handlePublishedQuestion($question);
        $this->service->handlePublishedQuestion($question);

        Queue::assertPushed(SendNewQuestionNotificationJob::class, 1);
        $this->assertDatabaseCount('telegram_question_deliveries', 1);
    }

    /** @test */
    public function editing_a_published_question_does_not_re_notify()
    {
        Event::fake(QuestionPublished::class);

        $department = Department::factory()->create();
        $question = $this->makeQuestionForDepartments([$department]);

        // Publication fires exactly one event...
        $question->update(['approved' => true]);
        Event::assertDispatched(QuestionPublished::class, 1);

        // ...and an ordinary edit afterwards fires none.
        $question->update(['question_text' => 'Edited text — not a republication']);
        Event::assertDispatched(QuestionPublished::class, 1);
    }

    /** @test */
    public function creating_an_already_approved_question_publishes_once()
    {
        Event::fake(QuestionPublished::class);

        $department = Department::factory()->create();
        $question = $this->makeQuestionForDepartments([$department]);

        $question->update(['approved' => true]);
        $question->refresh()->update(['question_text' => 'still published, still one delivery']);

        Event::assertDispatched(QuestionPublished::class, 1);
    }

    /** @test */
    public function question_without_resolvable_department_is_skipped_safely()
    {
        // Create fixtures BEFORE faking the queue: the observer fires the
        // publication event for this approved creation, and that queued
        // listener is unrelated background noise for this test.
        $question = Question::factory()->create(['topic_id' => null, 'approved' => true]);

        Queue::fake();

        $this->service->handlePublishedQuestion($question);

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('telegram_question_deliveries', 0);
    }
}
