<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class StudyPlanApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $student;
    protected Department $department;

    public function refreshDatabase(): void
    {
        // Fast path shared with the BI suite: BI_SKIP_MIGRATE=1 trusts the
        // pre-migrated shared test DB and wraps each test in a transaction
        // rolled back on teardown, so no suite can ever run migrate:fresh
        // against the shared database mid-run.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        parent::refreshDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The DepartmentObserver falls back to the first exam_categories row
        // when a department has no explicit category — guarantee one exists in
        // the (schema-only) shared test database.
        if (!DB::table('exam_categories')->exists()) {
            DB::table('exam_categories')->insert([
                'name' => 'Exit Exam', 'slug' => 'exit-exam',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        
        // Seed roles (schema-only shared DB has none) and resolve the student
        // role by slug instead of a hardcoded id — the roles table is not
        // guaranteed to assign 'student' id 3 in every environment.
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        $studentRoleId = (int) DB::table('roles')->where('slug', 'student')->value('id');
        $this->student = User::factory()->create(['role_id' => $studentRoleId]);
        $this->department = Department::factory()->create();
    }

    public function test_can_create_entrance_exam_study_plan_with_stream()
    {
        $payload = [
            'department_id' => $this->department->id,
            'purpose' => 'entrance_exam',
            'stream' => 'Natural Science',
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '14:00', 'end_time' => '16:00']
            ]
        ];

        $response = $this->actingAs($this->student, 'sanctum')->postJson('/api/v1/study-plans', $payload);

        $response->assertStatus(201)
                 ->assertJsonPath('data.purpose', 'entrance_exam')
                 ->assertJsonPath('data.stream', 'Natural Science');

        $this->assertDatabaseHas('study_plans', [
            'student_id' => $this->student->id,
            'purpose' => 'entrance_exam',
            'stream' => 'Natural Science',
        ]);
        
        $this->assertDatabaseHas('study_plan_availabilities', [
            'day_of_week' => 1,
        ]);
    }

    public function test_requires_stream_for_entrance_exam()
    {
        $payload = [
            'department_id' => $this->department->id,
            'purpose' => 'entrance_exam',
            // 'stream' missing
        ];

        $response = $this->actingAs($this->student, 'sanctum')->postJson('/api/v1/study-plans', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['stream']);
    }

    public function test_can_create_exit_exam_study_plan_fetches_courses()
    {
        // Create courses for the department
        $c1 = (int) Course::create(['code' => 'CS1', 'name' => 'Course One'])->id;
        $c2 = (int) Course::create(['code' => 'CS2', 'name' => 'Course Two'])->id;
        $this->department->courses()->attach([$c1, $c2]);
        
        $payload = [
            'department_id' => $this->department->id,
            'purpose' => 'exit_exam',
        ];

        $response = $this->actingAs($this->student, 'sanctum')->postJson('/api/v1/study-plans', $payload);

        $response->assertStatus(201);
        
        // Assert targets are populated from courses
        $this->assertCount(2, $response->json('data.targets'));
    }

    public function test_can_create_final_exam_with_custom_targets()
    {
        $course = Course::create(['code' => 'FC'.uniqid(), 'name' => 'Final Course']);
        
        $payload = [
            'department_id' => $this->department->id,
            'purpose' => 'final_exam',
            'targets' => [
                ['target_type' => 'course', 'course_id' => $course->id]
            ]
        ];

        $response = $this->actingAs($this->student, 'sanctum')->postJson('/api/v1/study-plans', $payload);

        $response->assertStatus(201);
        $this->assertCount(1, $response->json('data.targets'));
        $this->assertEquals($course->id, $response->json('data.targets.0.course_id'));
    }

    public function test_can_get_study_plans()
    {
        StudyPlan::factory()->count(3)->create(['student_id' => $this->student->id]);

        $response = $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/study-plans');

        $response->assertStatus(200)
                 ->assertJsonCount(3, 'data');
    }
}
