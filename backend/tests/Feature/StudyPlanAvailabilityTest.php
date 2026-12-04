<?php

namespace Tests\Feature;

use App\Models\StudyPlan;
use App\Models\StudyPlanAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyPlanAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $studyPlan;

    protected function setUp(): void
    {
        parent::setUp();
        // Create a student user
        $this->user = User::factory()->create(['role' => 'student']);
        $this->actingAs($this->user, 'sanctum');
        // Create a study plan for the user
        $this->studyPlan = StudyPlan::factory()->create(['student_id' => $this->user->id]);
    }

    /** @test */
    public function it_creates_availabilities_successfully()
    {
        $payload = [
            'availabilities' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00'],
                ['day_of_week' => 3, 'start_time' => '14:00', 'end_time' => '16:00'],
            ],
        ];

        $response = $this->postJson("/api/study-plans/{$this->studyPlan->id}/availability", $payload);
        $response->assertCreated();
        $this->assertCount(2, $this->studyPlan->availabilities);
    }

    /** @test */
    public function it_rejects_overlapping_availabilities_in_request()
    {
        // First create a valid availability
        StudyPlanAvailability::create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week' => 2,
            'start_time' => '10:00',
            'end_time' => '12:00',
        ]);

        $payload = [
            'availabilities' => [
                ['day_of_week' => 2, 'start_time' => '11:00', 'end_time' => '13:00'], // overlaps with existing
            ],
        ];

        $response = $this->postJson("/api/study-plans/{$this->studyPlan->id}/availability", $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['availabilities.0.start_time']);
    }

    /** @test */
    public function it_updates_an_availability_and_checks_overlap()
    {
        $availability = StudyPlanAvailability::create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week' => 4,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        // Attempt to update to overlapping time with another record
        StudyPlanAvailability::create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week' => 4,
            'start_time' => '11:00',
            'end_time' => '13:00',
        ]);

        $payload = [
            'start_time' => '11:30', // overlaps existing second record
            'end_time' => '12:30',
        ];

        $response = $this->putJson("/api/availability/{$availability->id}", $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['day_of_week']);
    }

    /** @test */
    public function it_deletes_an_availability()
    {
        $availability = StudyPlanAvailability::create([
            'study_plan_id' => $this->studyPlan->id,
            'day_of_week' => 5,
            'start_time' => '15:00',
            'end_time' => '17:00',
        ]);

        $response = $this->deleteJson("/api/availability/{$availability->id}");
        $response->assertOk();
        $this->assertDatabaseMissing('study_plan_availabilities', ['id' => $availability->id]);
    }
}
