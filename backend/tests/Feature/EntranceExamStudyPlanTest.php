<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyPlan;
use App\Models\StudyPlanTarget;
use App\Models\StudyPlanTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class EntranceExamStudyPlanTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $student;
    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student    = User::factory()->create(['role_id' => 3]);
        $this->department = Department::factory()->create();
    }

    /**
     * Test that creating an entrance_exam plan with Natural Science stream
     * automatically generates targets from the configured subjects.
     */
    public function test_entrance_exam_natural_science_creates_targets_from_config()
    {
        // Create courses matching the Natural Science config subjects
        $math    = Course::factory()->create(['name' => 'Mathematics', 'is_active' => true]);
        $physics = Course::factory()->create(['name' => 'Physics', 'is_active' => true]);
        $chem    = Course::factory()->create(['name' => 'Chemistry', 'is_active' => true]);
        $bio     = Course::factory()->create(['name' => 'Biology', 'is_active' => true]);
        $eng     = Course::factory()->create(['name' => 'English', 'is_active' => true]);
        $apt     = Course::factory()->create(['name' => 'Aptitude', 'is_active' => true]);
        $civ     = Course::factory()->create(['name' => 'Civics', 'is_active' => true]);

        // Create a course NOT in the config – should not appear
        Course::factory()->create(['name' => 'Art', 'is_active' => true]);

        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            'stream'        => 'Natural Science',
            'exam_date'     => now()->addDays(14)->toDateString(),
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
                ['day_of_week' => 3, 'start_time' => '14:00', 'end_time' => '16:00'],
            ],
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(201)
                 ->assertJsonPath('data.purpose', 'entrance_exam')
                 ->assertJsonPath('data.stream', 'Natural Science');

        $planId = $response->json('data.id');

        // Assert 7 targets created (one per Natural Science subject)
        $targetCount = StudyPlanTarget::where('study_plan_id', $planId)->count();
        $this->assertEquals(7, $targetCount);

        // Assert target course IDs match the natural science courses
        $targetCourseIds = StudyPlanTarget::where('study_plan_id', $planId)
            ->pluck('course_id')
            ->sort()
            ->values()
            ->toArray();

        $expectedIds = collect([$math, $physics, $chem, $bio, $eng, $apt, $civ])
            ->pluck('id')
            ->sort()
            ->values()
            ->toArray();

        $this->assertEquals($expectedIds, $targetCourseIds);
    }

    /**
     * Test that creating an entrance_exam plan with Social Science stream
     * picks the correct set of subjects.
     */
    public function test_entrance_exam_social_science_creates_targets_from_config()
    {
        // Social Science subjects
        Course::factory()->create(['name' => 'Mathematics', 'is_active' => true]);
        Course::factory()->create(['name' => 'English', 'is_active' => true]);
        Course::factory()->create(['name' => 'Aptitude', 'is_active' => true]);
        Course::factory()->create(['name' => 'Civics', 'is_active' => true]);
        Course::factory()->create(['name' => 'Economics', 'is_active' => true]);
        Course::factory()->create(['name' => 'Geography', 'is_active' => true]);
        Course::factory()->create(['name' => 'History', 'is_active' => true]);

        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            'stream'        => 'Social Science',
            'exam_date'     => now()->addDays(14)->toDateString(),
            'availabilities' => [
                ['day_of_week' => 2, 'start_time' => '10:00', 'end_time' => '12:00'],
            ],
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(201);

        $planId = $response->json('data.id');
        $targetCount = StudyPlanTarget::where('study_plan_id', $planId)->count();
        $this->assertEquals(7, $targetCount);
    }

    /**
     * Test that tasks are auto-generated when chapters exist for the courses.
     */
    public function test_entrance_exam_generates_tasks_from_chapters()
    {
        $math = Course::factory()->create(['name' => 'Mathematics', 'is_active' => true]);
        Chapter::factory()->create(['course_id' => $math->id, 'name' => 'Algebra', 'is_active' => true, 'order_index' => 1]);
        Chapter::factory()->create(['course_id' => $math->id, 'name' => 'Calculus', 'is_active' => true, 'order_index' => 2]);

        $physics = Course::factory()->create(['name' => 'Physics', 'is_active' => true]);
        Chapter::factory()->create(['course_id' => $physics->id, 'name' => 'Mechanics', 'is_active' => true, 'order_index' => 1]);

        // Create remaining Natural Science courses without chapters
        Course::factory()->create(['name' => 'Chemistry', 'is_active' => true]);
        Course::factory()->create(['name' => 'Biology', 'is_active' => true]);
        Course::factory()->create(['name' => 'English', 'is_active' => true]);
        Course::factory()->create(['name' => 'Aptitude', 'is_active' => true]);
        Course::factory()->create(['name' => 'Civics', 'is_active' => true]);

        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            'stream'        => 'Natural Science',
            'exam_date'     => now()->addDays(30)->toDateString(),
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
                ['day_of_week' => 3, 'start_time' => '14:00', 'end_time' => '16:00'],
                ['day_of_week' => 5, 'start_time' => '10:00', 'end_time' => '12:00'],
            ],
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(201);

        $planId = $response->json('data.id');

        // Math has 2 chapters, Physics has 1 chapter, others have 0 chapters -> fallback 1 unit each
        // Expected units: 2 (math chapters) + 1 (physics chapter) + 5 (course-level fallbacks) = 8
        $taskCount = StudyPlanTask::where('study_plan_id', $planId)->count();
        $this->assertEquals(8, $taskCount);
    }

    /**
     * Test that entrance_exam requires a stream field.
     */
    public function test_entrance_exam_requires_stream()
    {
        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            // stream is missing
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['stream']);
    }

    /**
     * Test that unknown stream returns empty targets (no crash).
     */
    public function test_entrance_exam_unknown_stream_creates_no_targets()
    {
        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            'stream'        => 'Unknown Stream',
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
            ],
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(201);

        $planId = $response->json('data.id');
        $targetCount = StudyPlanTarget::where('study_plan_id', $planId)->count();
        $this->assertEquals(0, $targetCount);
    }

    /**
     * Test that inactive courses are excluded from target generation.
     */
    public function test_entrance_exam_excludes_inactive_courses()
    {
        Course::factory()->create(['name' => 'Mathematics', 'is_active' => true]);
        Course::factory()->create(['name' => 'Physics', 'is_active' => false]); // inactive
        Course::factory()->create(['name' => 'Chemistry', 'is_active' => true]);
        Course::factory()->create(['name' => 'Biology', 'is_active' => true]);
        Course::factory()->create(['name' => 'English', 'is_active' => true]);
        Course::factory()->create(['name' => 'Aptitude', 'is_active' => true]);
        Course::factory()->create(['name' => 'Civics', 'is_active' => true]);

        $payload = [
            'department_id' => $this->department->id,
            'purpose'       => 'entrance_exam',
            'stream'        => 'Natural Science',
            'exam_date'     => now()->addDays(14)->toDateString(),
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
            ],
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans', $payload);

        $response->assertStatus(201);

        $planId = $response->json('data.id');
        // Physics is inactive, so only 6 targets
        $targetCount = StudyPlanTarget::where('study_plan_id', $planId)->count();
        $this->assertEquals(6, $targetCount);
    }

    /**
     * Test that the config is easily extensible by verifying config() access.
     */
    public function test_config_returns_expected_streams()
    {
        $streams = config('entrance_exam.streams');

        $this->assertIsArray($streams);
        $this->assertArrayHasKey('Natural Science', $streams);
        $this->assertArrayHasKey('Social Science', $streams);
        $this->assertContains('Mathematics', $streams['Natural Science']);
        $this->assertContains('Economics', $streams['Social Science']);
        $this->assertNotContains('Economics', $streams['Natural Science']);
    }
}
