<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyPlan;
use App\Models\StudyPlanTarget;
use App\Models\StudyPlanTask;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyMaterialApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $student;
    protected StudyPlan $studyPlan;
    protected StudyPlanTask $task;
    protected StudyPlanTarget $target;
    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->student = User::factory()->create();

        $college = College::create(['name' => 'Test College']);
        $department = Department::create(['name' => 'Test Department', 'college_id' => $college->id]);

        $this->studyPlan = StudyPlan::factory()->create([
            'student_id' => $this->student->id,
            'department_id' => $department->id,
        ]);

        $this->course = Course::create(['code' => 'TPC-101', 'name' => 'Test Course', 'is_active' => true]);

        $this->target = StudyPlanTarget::create([
            'study_plan_id' => $this->studyPlan->id,
            'target_type' => 'course',
            'course_id' => $this->course->id,
        ]);

        $this->task = StudyPlanTask::create([
            'study_plan_id' => $this->studyPlan->id,
            'study_plan_target_id' => $this->target->id,
            'title' => 'Read Chapter',
            'scheduled_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'status' => 'pending',
            'order' => 1,
        ]);
    }

    public function test_can_get_materials_for_task()
    {
        StudyMaterial::create([
            'title' => 'PDF Material',
            'type' => 'other',
            'file_path' => 'materials/test.pdf',
            'file_extension' => 'pdf',
            'course_id' => $this->course->id,
            'created_by' => $this->student->id,
            'is_active' => true,
        ]);

        $otherCourse = Course::create(['code' => 'TPC-999', 'name' => 'Unrelated Course', 'is_active' => true]);
        StudyMaterial::create([
            'title' => 'Wrong Material',
            'type' => 'other',
            'file_path' => 'materials/wrong.pdf',
            'file_extension' => 'pdf',
            'course_id' => $otherCourse->id, // Should not match
            'created_by' => $this->student->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->student, 'sanctum')
                         ->getJson("/api/study-plan-tasks/{$this->task->id}/materials");

        $response->assertStatus(200)
                 ->assertJsonCount(1, 'data')
                 ->assertJsonPath('data.0.title', 'PDF Material');
    }

    public function test_unauthorized_user_cannot_get_materials()
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser, 'sanctum')
                         ->getJson("/api/study-plan-tasks/{$this->task->id}/materials");

        $response->assertStatus(403);
    }
}
