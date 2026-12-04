<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\StudyQuiz;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentTopicPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    public function test_submitting_quiz_updates_topic_performance()
    {
        $student = User::factory()->create();
        $student->assignRole('student');

        $topic1 = Topic::factory()->create();
        $topic2 = Topic::factory()->create();

        $plan = StudyPlan::factory()->create(['student_id' => $student->id]);
        $task = StudyPlanTask::factory()->create([
            'study_plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $quiz = StudyQuiz::create([
            'study_plan_task_id' => $task->id,
            'student_id' => $student->id,
            'size' => 3,
            'status' => 'pending',
        ]);

        // Questions for topic 1
        $q1 = Question::factory()->create(['topic_id' => $topic1->id, 'approved' => true]);
        $q1Correct = QuestionOption::factory()->create(['question_id' => $q1->id, 'is_correct' => true]);
        
        $q2 = Question::factory()->create(['topic_id' => $topic1->id, 'approved' => true]);
        $q2Correct = QuestionOption::factory()->create(['question_id' => $q2->id, 'is_correct' => true]);

        // Question for topic 2
        $q3 = Question::factory()->create(['topic_id' => $topic2->id, 'approved' => true]);
        $q3Correct = QuestionOption::factory()->create(['question_id' => $q3->id, 'is_correct' => true]);

        $answers = [
            ['question_id' => $q1->id, 'selected_option_id' => $q1Correct->id], // Topic 1: Correct
            ['question_id' => $q2->id, 'selected_option_id' => null], // Topic 1: Wrong
            ['question_id' => $q3->id, 'selected_option_id' => $q3Correct->id], // Topic 2: Correct
        ];

        $response = $this->actingAs($student, 'sanctum')->postJson("/api/study-quizzes/{$quiz->id}/submit", [
            'answers' => $answers
        ]);

        $response->assertStatus(200);

        // Assert performance for Topic 1
        $this->assertDatabaseHas('student_topic_performance', [
            'student_id' => $student->id,
            'topic_id' => $topic1->id,
            'total_questions' => 2,
            'correct_answers' => 1,
            'wrong_answers' => 1,
            'mastery_score' => 50.00,
        ]);

        // Assert performance for Topic 2
        $this->assertDatabaseHas('student_topic_performance', [
            'student_id' => $student->id,
            'topic_id' => $topic2->id,
            'total_questions' => 1,
            'correct_answers' => 1,
            'wrong_answers' => 0,
            'mastery_score' => 100.00,
        ]);
    }

    public function test_can_fetch_performance_overview_and_topics()
    {
        $student = User::factory()->create();
        $student->assignRole('student');

        $topic1 = Topic::factory()->create(['topic_name' => 'Math']);

        \App\Models\StudentTopicPerformance::create([
            'student_id' => $student->id,
            'topic_id' => $topic1->id,
            'total_questions' => 10,
            'correct_answers' => 8,
            'wrong_answers' => 2,
            'mastery_score' => 80.00,
        ]);

        $responseOverview = $this->actingAs($student, 'sanctum')->getJson('/api/student/performance');
        $responseOverview->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'total_questions' => 10,
                    'correct_answers' => 8,
                    'wrong_answers' => 2,
                    'mastery_score' => 80.00,
                ]
            ]);

        $responseTopics = $this->actingAs($student, 'sanctum')->getJson('/api/student/performance/topics');
        $responseTopics->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'topic_id',
                        'total_questions',
                        'mastery_score',
                        'topic' => [
                            'id',
                            'topic_name'
                        ]
                    ]
                ]
            ]);
    }
}
