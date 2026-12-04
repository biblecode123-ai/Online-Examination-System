<?php

namespace Tests\Feature;

use App\Models\StudyPlan;
use App\Models\StudyPlanAvailability;
use App\Models\User;
use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyPlanAvailabilityApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $student;
    protected StudyPlan $studyPlan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->create(['role_id' => 3]);
        $department = Department::factory()->create();
        $this->studyPlan = StudyPlan::factory()->create([
            'student_id'    => $this->student->id,
            'department_id' => $department->id,
            'purpose'       => 'final_exam',
        ]);
    }

    // ------------------------------------------------------------------
    // POST /study-plans/{id}/availability
    // ------------------------------------------------------------------

    public function test_student_can_create_availability()
    {
        $payload = [
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00'],
                ['day_of_week' => 3, 'start_time' => '14:00', 'end_time' => '16:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(201)
                 ->assertJsonCount(2, 'availabilities');

        $this->assertDatabaseHas('study_plan_availabilities', [
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 1,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);
    }

    public function test_create_availability_fails_with_invalid_day_of_week()
    {
        $payload = [
            'availabilities' => [
                ['day_of_week' => 7, 'start_time' => '08:00', 'end_time' => '10:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['availabilities.0.day_of_week']);
    }

    public function test_create_availability_fails_when_end_time_before_start_time()
    {
        $payload = [
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '08:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['availabilities.0.end_time']);
    }

    public function test_create_availability_fails_when_overlapping_existing_record()
    {
        // Seed an existing availability: Monday 08:00–10:00
        StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 1,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        // Try to add Monday 09:00–11:00 (overlaps)
        $payload = [
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(422);
    }

    public function test_create_availability_fails_when_submitted_records_overlap_each_other()
    {
        // Two overlapping slots in the same request payload
        $payload = [
            'availabilities' => [
                ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00'],
                ['day_of_week' => 2, 'start_time' => '10:00', 'end_time' => '14:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(422);
    }

    public function test_create_availability_succeeds_when_same_day_non_overlapping()
    {
        // Same day, but non-overlapping time slots
        $payload = [
            'availabilities' => [
                ['day_of_week' => 4, 'start_time' => '08:00', 'end_time' => '10:00'],
                ['day_of_week' => 4, 'start_time' => '10:00', 'end_time' => '12:00'],
            ],
        ];

        $response = $this->actingAs($this->student)
            ->postJson('/api/study-plans/' . $this->studyPlan->id . '/availability', $payload);

        $response->assertStatus(201)
                 ->assertJsonCount(2, 'availabilities');
    }

    // ------------------------------------------------------------------
    // GET /study-plans/{id}/availability
    // ------------------------------------------------------------------

    public function test_student_can_get_availabilities()
    {
        StudyPlanAvailability::factory()->count(3)->create([
            'study_plan_id' => $this->studyPlan->id,
            'start_time'    => '08:00:00',
            'end_time'      => '09:00:00',
        ]);

        $response = $this->actingAs($this->student)
            ->getJson('/api/study-plans/' . $this->studyPlan->id . '/availability');

        $response->assertStatus(200)
                 ->assertJsonCount(3, 'data');
    }

    public function test_unauthorized_student_cannot_get_availability()
    {
        $otherStudent = User::factory()->create(['role_id' => 3]);

        $response = $this->actingAs($otherStudent)
            ->getJson('/api/study-plans/' . $this->studyPlan->id . '/availability');

        $response->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // PUT /availability/{id}
    // ------------------------------------------------------------------

    public function test_student_can_update_availability()
    {
        $availability = StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 1,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        $response = $this->actingAs($this->student)
            ->putJson('/api/availability/' . $availability->id, [
                'start_time' => '09:00',
                'end_time'   => '11:00',
            ]);

        $response->assertStatus(200)
                 ->assertJsonPath('data.start_time', '09:00:00');

        $this->assertDatabaseHas('study_plan_availabilities', [
            'id'         => $availability->id,
            'start_time' => '09:00:00',
            'end_time'   => '11:00:00',
        ]);
    }

    public function test_update_availability_fails_when_overlapping_another_record()
    {
        // Create two non-overlapping slots
        StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 1,
            'start_time'    => '12:00:00',
            'end_time'      => '14:00:00',
        ]);

        $availability = StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 1,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        // Try to extend the second slot so it overlaps the first
        $response = $this->actingAs($this->student)
            ->putJson('/api/availability/' . $availability->id, [
                'start_time' => '08:00',
                'end_time'   => '13:00',
            ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['start_time']);
    }

    public function test_update_availability_succeeds_without_overlapping_itself()
    {
        $availability = StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 2,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        // Update within same window (should not falsely overlap itself)
        $response = $this->actingAs($this->student)
            ->putJson('/api/availability/' . $availability->id, [
                'start_time' => '08:30',
                'end_time'   => '10:30',
            ]);

        $response->assertStatus(200);
    }

    // ------------------------------------------------------------------
    // DELETE /availability/{id}
    // ------------------------------------------------------------------

    public function test_student_can_delete_availability()
    {
        $availability = StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 5,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        $response = $this->actingAs($this->student)
            ->deleteJson('/api/availability/' . $availability->id);

        $response->assertStatus(200)
                 ->assertJsonFragment(['message' => 'Study plan availability deleted successfully.']);

        $this->assertDatabaseMissing('study_plan_availabilities', [
            'id' => $availability->id,
        ]);
    }

    public function test_unauthorized_student_cannot_delete_availability()
    {
        $otherStudent = User::factory()->create(['role_id' => 3]);

        $availability = StudyPlanAvailability::factory()->create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week'   => 5,
            'start_time'    => '08:00:00',
            'end_time'      => '10:00:00',
        ]);

        $response = $this->actingAs($otherStudent)
            ->deleteJson('/api/availability/' . $availability->id);

        $response->assertStatus(403);

        $this->assertDatabaseHas('study_plan_availabilities', [
            'id' => $availability->id,
        ]);
    }
}
