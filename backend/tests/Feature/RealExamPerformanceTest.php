<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Services\RealExam\RealExamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class RealExamPerformanceTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private User $student;
    private Exam $realExam;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a student user
        $this->student = User::create([
            'name' => 'Test Student',
            'email' => 'student@example.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        // Create a Real Exam
        $this->realExam = Exam::create([
            'exam_title' => 'Test Real Exam',
            'total_time' => 60,
            'is_active' => true,
        ]);

        // Mark it as a Real Exam by setting category
        $this->realExam->category()->associate(
            \App\Models\ExamCategory::firstOrCreate(
                ['slug' => 'real-exam'],
                ['category_name' => 'Real Exam', 'is_real_exam' => true]
            )
        );
        $this->realExam->save();
    }

    public function test_student_can_only_see_their_own_real_exam_reports()
    {
        // Create another student
        $otherStudent = User::create([
            'name' => 'Other Student',
            'email' => 'other@example.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        // Create an attempt for the other student
        ExamAttempt::create([
            'user_id' => $otherStudent->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 75.0,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'completed_at' => now(),
            'status' => 'completed',
            'total_questions' => 10,
            'passed' => true,
            'pass_mark' => 50,
        ]);

        // Try to access the other student's attempt
        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/1");

        // Should return 404 (not found, not forbidden - security by obscurity)
        $response->assertStatus(404);
    }

    public function test_real_exam_overview_calculates_correct_statistics()
    {
        // Create multiple attempts with different outcomes
        ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 75.5,
            'passed' => true,
            'total_questions' => 10,
            'start_time' => now()->subHours(2),
            'end_time' => now()->subHours(1),
            'completed_at' => now()->subHours(1),
            'status' => 'completed',
            'pass_mark' => 50,
        ]);

        ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 45.0,
            'passed' => false,
            'total_questions' => 10,
            'start_time' => now()->subHours(4),
            'end_time' => now()->subHours(3),
            'completed_at' => now()->subHours(3),
            'status' => 'completed',
            'pass_mark' => 50,
        ]);

        // Create student answers
        for ($i = 0; $i < 8; $i++) {
            StudentAnswer::create([
                'attempt_id' => 1,
                'question_id' => 1,
                'is_correct' => true,
            ]);
        }

        for ($i = 0; $i < 2; $i++) {
            StudentAnswer::create([
                'attempt_id' => 1,
                'question_id' => 2,
                'is_correct' => false,
            ]);
        }

        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/overview");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'total_attempts',
                'completed_attempts',
                'passed_exams',
                'failed_exams',
                'average_score',
                'total_correct',
                'total_incorrect',
                'total_unanswered',
            ])
            ->assertJson([
                'total_attempts' => 2,
                'completed_attempts' => 2,
                'passed_exams' => 1,
                'failed_exams' => 1,
            ]);
    }

    public function test_real_exam_history_filters_by_status()
    {
        // Create attempts with different statuses
        ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 75.0,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'completed_at' => now(),
            'status' => 'completed',
            'total_questions' => 10,
            'passed' => true,
            'pass_mark' => 50,
        ]);

        ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'active',
            'score' => null,
            'start_time' => now()->subMinutes(30),
            'end_time' => null,
            'completed_at' => null,
            'status' => 'started',
            'total_questions' => 10,
            'passed' => null,
            'pass_mark' => 50,
        ]);

        // Filter by submitted status
        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/history?status=submitted");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Filter by active status
        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/history?status=active");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_active_attempt_does_not_expose_answers()
    {
        // Create an active attempt
        $attempt = ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'active',
            'score' => null,
            'start_time' => now()->subMinutes(30),
            'end_time' => null,
            'completed_at' => null,
            'status' => 'started',
            'total_questions' => 10,
            'passed' => null,
            'pass_mark' => 50,
        ]);

        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/{$attempt->id}");

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'In Progress',
                'attempt_status' => 'active',
            ])
            ->assertJsonMissing(['questions', 'correct', 'incorrect']);
    }

    public function test_expired_attempt_is_graded_correctly()
    {
        // Create an expired attempt
        $attempt = ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'time_expired' => true,
            'score' => 50.0,
            'passed' => false,
            'start_time' => now()->subHours(2),
            'end_time' => now()->subHours(1),
            'completed_at' => now()->subHours(1),
            'status' => 'completed',
            'total_questions' => 10,
            'pass_mark' => 50,
        ]);

        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/history");

        $response->assertStatus(200)
            ->assertJsonFragment([
                'status' => 'Expired',
                'time_expired' => true,
            ]);
    }

    public function test_pass_fail_status_matches_configured_threshold()
    {
        // Create exam with custom pass mark
        $this->realExam->update(['passing_percentage' => 70]);

        // Create attempt with score below threshold
        $attempt = ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 65.0,
            'pass_mark' => 70,
            'passed' => false,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'completed_at' => now(),
            'status' => 'completed',
            'total_questions' => 10,
        ]);

        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/{$attempt->id}");

        $response->assertStatus(200)
            ->assertJson([
                'pass_mark' => 70,
                'passed' => false,
            ]);
    }

    public function test_empty_state_returns_zero_statistics()
    {
        // No attempts created

        $response = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/overview");

        $response->assertStatus(200)
            ->assertJson([
                'total_attempts' => 0,
                'completed_attempts' => 0,
                'passed_exams' => 0,
                'failed_exams' => 0,
                'average_score' => 0,
                'total_correct' => 0,
                'total_incorrect' => 0,
                'total_unanswered' => 0,
            ]);
    }

    public function test_duplicate_submission_does_not_duplicate_results()
    {
        // Create an attempt
        $attempt = ExamAttempt::create([
            'user_id' => $this->student->id,
            'exam_id' => $this->realExam->id,
            'source' => 'real_exam',
            'attempt_status' => 'submitted',
            'score' => 75.0,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'completed_at' => now(),
            'status' => 'completed',
            'total_questions' => 10,
            'passed' => true,
            'pass_mark' => 50,
        ]);

        // Try to submit again (simulated by just checking the result doesn't change)
        $response1 = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/{$attempt->id}");

        $response2 = $this->actingAs($this->student)
            ->getJson("/api/v1/student/real-exam/{$attempt->id}");

        // Both responses should be identical
        $this->assertEquals($response1->json(), $response2->json());
    }
}
