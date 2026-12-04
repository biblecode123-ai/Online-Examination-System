<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;/**
 * Regression tests for the production failures observed on
 * ofijan.barakaagroplc.com:
 *
 *   1. GET /api/v1/exams/public        → 500  (withCount('questionsLegacy') — the
 *                                              relation does not exist on Exam)
 *   2. GET /api/v1/exams/public?category=quiz → 500 (same root cause)
 *
 * The historical /exams/daily-quizzes regression tests were removed: those
 * routes were retired by the quiz-engine refactor and nothing calls them.
 */
class PublicExamEndpointsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('exam_categories')) {
            $this->createTables();
            $this->seedData();
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    // ─── Table Creation ──────────────────────────────────────────

    private function createTables(): void
    {
        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_premium')->default(false);
            $table->boolean('email_verified')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('colleges', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('abbreviation')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('departments', function ($table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('college_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courses', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_categories', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('category_name')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exams', function ($table) {
            $table->id();
            $table->string('exam_title');
            $table->string('academic_year')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->string('password')->nullable();
            $table->integer('total_time')->default(1440);
            $table->integer('passing_percentage')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_premium')->default(true);
            // The Exam model's creating hook derives audience from is_premium;
            // without this column every Exam::create() fails since the model
            // started persisting it (2026_08_13_143522 migration).
            $table->enum('audience', ['public', 'premium', 'tutorial', 'specific'])->default('public');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('questions', function ($table) {
            $table->id();
            $table->text('question_text');
            $table->string('question_type')->default('multiple_choice');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_questions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('question_id');
            $table->integer('order_number')->default(0);
            $table->integer('points')->default(1);
            $table->timestamps();
        });
    }

    // ─── Seeding ─────────────────────────────────────────────────

    private function seedData(): void
    {
        Role::create(['id' => 1, 'name' => 'Administrator', 'slug' => 'admin']);
        Role::create(['id' => 2, 'name' => 'Student', 'slug' => 'student']);
    }

    private function makeExam(string $title, string $categorySlug, int $questionCount = 0): Exam
    {
        $creator = User::create([
            'name'  => 'Quiz Author',
            'email' => 'author_' . uniqid() . '@ofijan.com',
            'password' => bcrypt('password'),
            'role_id' => 1,
        ]);

        $category = ExamCategory::create([
            'name' => ucfirst(str_replace('-', ' ', $categorySlug)),
            'category_name' => ucfirst(str_replace('-', ' ', $categorySlug)),
            'slug' => $categorySlug,
        ]);

        $department = Department::create(['name' => 'Computer Science']);
        $course = Course::create(['name' => 'Algorithms', 'code' => 'CS201']);

        $exam = Exam::create([
            'exam_title'    => $title,
            'category_id'   => $category->id,
            'department_id' => $department->id,
            'course_id'     => $course->id,
            'total_time'    => 900,
            'created_by'    => $creator->id,
            'is_active'     => true,
            'is_premium'    => true,
            // The guest-facing public listing filters on audience
            // (EntitlementService); the model would otherwise derive
            // 'premium' from is_premium and hide the exam from this suite's
            // unauthenticated requests.
            'audience'      => 'public',
        ]);

        for ($i = 0; $i < $questionCount; $i++) {
            $question = Question::create([
                'question_text' => "Question {$i} for {$title}",
                'question_type' => 'multiple_choice',
            ]);
            DB::table('exam_questions')->insert([
                'exam_id'       => $exam->id,
                'question_id'   => $question->id,
                'order_number'  => $i,
                'points'        => 1,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return $exam;
    }

    // ─── Tests ───────────────────────────────────────────────────

    /** @test */
    public function public_exams_list_returns_200_with_counts()
    {
        $this->makeExam('Daily Quiz One', 'daily-quiz', 3);
        $this->makeExam('General Exam', 'entrance', 2);

        $response = $this->getJson('/api/v1/exams/public');

        $response->assertStatus(200);

        $data = collect($response->json('data'));
        $this->assertNotEmpty($data);

        // The per-item questions_count must be a real number, not null
        // (this used to be null because withCount read a non-existent
        // questionsLegacy relation and total_questions_count was never set).
        // SQLite returns counts as strings, so assert numeric, not int.
        foreach ($data as $item) {
            $this->assertIsNumeric($item['questions_count'], 'questions_count must be numeric, got: ' . var_export($item['questions_count'], true));
        }

        // And it must be the real count: the General Exam has 2 questions.
        $general = $data->firstWhere('exam_title', 'General Exam');
        $this->assertEquals(2, (int) $general['questions_count']);

        // The daily-quiz exam is hidden from guests (not premium).
        $titles = $data->pluck('exam_title')->all();
        $this->assertNotContains('Daily Quiz One', $titles);
        $this->assertContains('General Exam', $titles);
    }

    /** @test */
    public function public_exams_filter_by_category_returns_200()
    {
        $this->makeExam('Daily Quiz Two', 'daily-quiz', 2);

        // Regression: with category=quiz the handler used to 500 on
        // withCount('questionsLegacy').
        $response = $this->getJson('/api/v1/exams/public?category=quiz');

        $response->assertStatus(200);
        $this->assertIsArray($response->json('data'));
    }

    /** @test */
    public function public_exam_show_returns_200_with_count()
    {
        $exam = $this->makeExam('Detailed Exam', 'entrance', 4);

        // show() had the identical withCount('questionsLegacy') 500.
        $response = $this->getJson('/api/v1/exams/public/' . $exam->id);

        $response->assertStatus(200);
        $this->assertEquals(4, (int) $response->json('questions_count'));
    }

    /** @test */
    public function get_by_category_returns_200_with_counts()
    {
        // A category whose slug is literally 'quiz' (like the frontend's
        // /exams/public?category=quiz filter) — getByCategory had the same
        // withCount('questionsLegacy') 500.
        $quizCategory = ExamCategory::create([
            'name'          => 'Quiz',
            'category_name' => 'Quiz',
            'slug'          => 'quiz',
        ]);

        $creator = User::create([
            'name'     => 'Quiz Author',
            'email'    => 'author_cat_' . uniqid() . '@ofijan.com',
            'password' => bcrypt('password'),
            'role_id'  => 1,
        ]);

        $exam = Exam::create([
            'exam_title'  => 'Categorized Quiz',
            'category_id' => $quizCategory->id,
            'total_time'  => 600,
            'created_by'  => $creator->id,
            'is_active'   => true,
            'is_premium'  => true,
            'audience'    => 'public',
        ]);

        for ($i = 0; $i < 2; $i++) {
            $question = Question::create([
                'question_text' => 'Cat Q ' . $i,
                'question_type' => 'multiple_choice',
            ]);
            DB::table('exam_questions')->insert([
                'exam_id'      => $exam->id,
                'question_id'  => $question->id,
                'order_number' => $i,
                'points'       => 1,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        $response = $this->getJson('/api/v1/exams/public/category/quiz');

        $response->assertStatus(200);

        $data = collect($response->json('data'));
        $this->assertNotEmpty($data);
        $this->assertEquals(2, (int) $data->first()['questions_count']);
        // The aggregate sum must also be populated (sums the questions_count alias).
        $this->assertEquals(2, (int) $response->json('questions_count'));
    }
}
