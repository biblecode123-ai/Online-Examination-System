<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\StudyPlan;
use App\Models\StudyPlanTarget;
use App\Models\User;
use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class StudyPlanTargetApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $student;
    protected StudyPlan $studyPlan;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->student = User::factory()->create(['role_id' => 3]); // Assuming 3 is student
        $department = Department::factory()->create();
        $this->studyPlan = StudyPlan::factory()->create([
            'student_id' => $this->student->id,
            'department_id' => $department->id,
            'purpose' => 'final_exam',
        ]);
    }

    public function test_student_can_add_targets_to_study_plan()
    {
        $course = Course::factory()->create();
        $chapter = Chapter::factory()->create(['course_id' => $course->id]);

        $payload = [
            'targets' => [
                [
                    'target_type' => 'course',
                    'course_id' => $course->id
                ],
                [
                    'target_type' => 'chapter',
                    'chapter_id' => $chapter->id
                ]
            ]
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans/' . $this->studyPlan->id . '/targets', $payload);

        $response->assertStatus(201)
                 ->assertJsonCount(2, 'targets');

        $this->assertDatabaseHas('study_plan_targets', [
            'study_plan_id' => $this->studyPlan->id,
            'target_type' => 'course',
            'course_id' => $course->id
        ]);

        $this->assertDatabaseHas('study_plan_targets', [
            'study_plan_id' => $this->studyPlan->id,
            'target_type' => 'chapter',
            'chapter_id' => $chapter->id
        ]);
    }

    public function test_target_validation()
    {
        $payload = [
            'targets' => [
                [
                    'target_type' => 'course',
                    // missing course_id
                ]
            ]
        ];

        $response = $this->actingAs($this->student)->postJson('/api/study-plans/' . $this->studyPlan->id . '/targets', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['targets.0.course_id']);
    }

    public function test_student_can_get_targets()
    {
        $course = Course::factory()->create();
        StudyPlanTarget::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'target_type' => 'course',
            'course_id' => $course->id
        ]);

        $response = $this->actingAs($this->student)->getJson('/api/study-plans/' . $this->studyPlan->id . '/targets');

        $response->assertStatus(200)
                 ->assertJsonCount(1, 'data');
    }

    public function test_student_can_delete_target()
    {
        $course = Course::factory()->create();
        $target = StudyPlanTarget::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'target_type' => 'course',
            'course_id' => $course->id
        ]);

        $response = $this->actingAs($this->student)->deleteJson('/api/study-plan-targets/' . $target->id);

        $response->assertStatus(200);

        $this->assertDatabaseMissing('study_plan_targets', [
            'id' => $target->id
        ]);
    }
}
