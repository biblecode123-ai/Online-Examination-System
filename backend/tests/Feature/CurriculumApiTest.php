<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use App\Models\Curriculum;
use App\Models\Course;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurriculumApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $student;
    protected Department $department;
    protected College $college;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup users
        // Assumes role_id 1 is admin, role_id 3 is student
        $this->admin = User::factory()->create(['role_id' => 1]);
        $this->student = User::factory()->create(['role_id' => 3]);

        // Setup base models
        $this->college = College::factory()->create();
        $this->department = Department::factory()->create(['college_id' => $this->college->id]);
    }

    /**
     * Test public endpoints
     */
    public function test_public_can_access_colleges_and_departments()
    {
        $response = $this->getJson('/api/colleges/list-all');
        $response->assertStatus(200);

        $response = $this->getJson('/api/departments/list-all');
        $response->assertStatus(200);
    }

    /**
     * Test guests cannot access protected read endpoints
     */
    public function test_guest_cannot_access_curriculum_read_endpoints()
    {
        $response = $this->getJson("/api/curriculum/tree/{$this->department->id}");
        $response->assertStatus(401); // Requires Authentication
    }

    /**
     * Test authorized student can read curriculum tree & curricula
     */
    public function test_student_can_read_curriculum_endpoints()
    {
        $curriculum = Curriculum::create([
            'department_id' => $this->department->id,
            'name' => 'CS Curriculum 2026',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->student)
                         ->getJson("/api/curriculum/curricula/{$this->department->id}");
        
        $response->assertStatus(200)
                 ->assertJsonPath('data.0.name', 'CS Curriculum 2026');

        $response = $this->actingAs($this->student)
                         ->getJson("/api/curriculum/tree/{$this->department->id}");
        $response->assertStatus(200);
    }

    /**
     * Test admin can perform CRUD on curriculum
     */
    public function test_admin_can_create_curriculum()
    {
        $payload = [
            'department_id' => $this->department->id,
            'name' => 'Admin Seeded Curriculum',
            'version' => 'v1.0',
            'academic_year' => '2026',
            'description' => 'Test Description',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->admin)
                         ->postJson('/api/curriculum/curricula', $payload);

        $response->assertStatus(201)
                 ->assertJsonPath('data.name', 'Admin Seeded Curriculum');

        $this->assertDatabaseHas('curricula', [
            'name' => 'Admin Seeded Curriculum',
            'version' => 'v1.0',
        ]);
    }

    /**
     * Test non-admin cannot perform CRUD on curriculum
     */
    public function test_student_cannot_create_curriculum()
    {
        $payload = [
            'department_id' => $this->department->id,
            'name' => 'Student Seeded Curriculum',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->student)
                         ->postJson('/api/curriculum/curricula', $payload);

        $response->assertStatus(403); // Forbidden
    }

    /**
     * Test course creation and listing
     */
    public function test_admin_can_create_course()
    {
        $curriculum = Curriculum::create([
            'department_id' => $this->department->id,
            'name' => 'CS Curriculum 2026',
            'is_active' => true,
        ]);

        $payload = [
            'curriculum_id' => $curriculum->id,
            'department_id' => $this->department->id,
            'code' => 'CS-101',
            'name' => 'Intro to Programming',
            'credit_hours' => 3,
            'is_active' => true,
        ];

        $response = $this->actingAs($this->admin)
                         ->postJson('/api/curriculum/courses', $payload);

        $response->assertStatus(201)
                 ->assertJsonPath('data.name', 'Intro to Programming');

        $this->assertDatabaseHas('courses', [
            'code' => 'CS-101',
            'name' => 'Intro to Programming',
        ]);
    }

    /**
     * Test chapter creation
     */
    public function test_admin_can_create_chapter()
    {
        $curriculum = Curriculum::create([
            'department_id' => $this->department->id,
            'name' => 'CS Curriculum 2026',
            'is_active' => true,
        ]);

        $course = Course::create([
            'curriculum_id' => $curriculum->id,
            'department_id' => $this->department->id,
            'name' => 'Intro to Programming',
            'is_active' => true,
        ]);

        $payload = [
            'course_id' => $course->id,
            'name' => 'Chapter 1: Basics',
            'order_index' => 1,
            'is_active' => true,
        ];

        $response = $this->actingAs($this->admin)
                         ->postJson('/api/curriculum/chapters', $payload);

        $response->assertStatus(201)
                 ->assertJsonPath('data.name', 'Chapter 1: Basics');
    }
}
