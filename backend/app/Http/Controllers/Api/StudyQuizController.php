<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudyPlanTask;
use App\Models\StudyQuiz;
use App\Models\StudyQuizAnswer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudyQuizController extends Controller
{
    /**
     * Generate a study quiz for a study plan task.
     */
    public function generateQuiz(Request $request, $taskId)
    {
        $task = StudyPlanTask::with('target')->findOrFail($taskId);
        
        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $size = $request->input('size', 5);
        if (!in_array($size, [5, 10, 20])) {
            return response()->json(['message' => 'Invalid quiz size. Allowed sizes: 5, 10, 20'], 400);
        }

        $target = $task->target;
        if (!$target) {
            return response()->json(['message' => 'Task has no associated target'], 400);
        }

        // Scope questions by the target's curriculum anchor. The questions table
        // anchors on topic_id + sub_topic_id only (course_id/chapter_id columns
        // were removed in 2026_06_20_133838), so course/chapter targets are
        // resolved through the curriculum hierarchy.
        $query = Question::query()->where('approved', true);

        if ($target->topic_id) {
            $query->where('topic_id', $target->topic_id);
            if ($target->sub_topic_id) {
                $query->where('sub_topic_id', $target->sub_topic_id);
            }
        } elseif ($target->chapter_id) {
            // Topics registered under the chapter (topics.chapter_id).
            $query->whereHas('topic', function ($tq) use ($target) {
                $tq->where('chapter_id', $target->chapter_id);
            });
        } elseif ($target->course_id) {
            $query->whereHas('topic.chapter', function ($cq) use ($target) {
                $cq->where('course_id', $target->course_id);
            });
        }

        $questions = $query->inRandomOrder()->limit($size)->get();

        if ($questions->isEmpty()) {
            return response()->json(['message' => 'No questions found for this target'], 404);
        }

        $quiz = StudyQuiz::create([
            'study_plan_task_id' => $task->id,
            'student_id' => auth()->id(),
            'size' => $questions->count(),
            'status' => 'pending',
        ]);

        // Attach questions without correct answers initially
        $quizQuestions = $questions->map(function ($q) {
            return [
                'id' => $q->id,
                'question_text' => $q->question_text,
                'question_type' => $q->question_type,
                'options' => $q->options()->select('id', 'question_id', 'option_text')->get()
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'quiz' => $quiz,
                'questions' => $quizQuestions
            ]
        ], 201);
    }

    /**
     * Submit answers for a study quiz.
     */
    public function submitQuiz(Request $request, $quizId)
    {
        $quiz = StudyQuiz::findOrFail($quizId);

        if ($quiz->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($quiz->status === 'completed') {
            return response()->json(['message' => 'Quiz already submitted'], 400);
        }

        $answers = $request->input('answers', []);
        $score = 0;

        DB::beginTransaction();

        try {
            foreach ($answers as $answerData) {
                $questionId = $answerData['question_id'] ?? null;
                $selectedOptionId = $answerData['selected_option_id'] ?? null;

                if (!$questionId) continue;

                $isCorrect = false;

                if ($selectedOptionId) {
                    $option = QuestionOption::where('question_id', $questionId)
                                            ->where('id', $selectedOptionId)
                                            ->first();
                    if ($option && $option->is_correct) {
                        $isCorrect = true;
                        $score++;
                    }
                }

                StudyQuizAnswer::create([
                    'study_quiz_id' => $quiz->id,
                    'question_id' => $questionId,
                    'selected_option_id' => $selectedOptionId,
                    'is_correct' => $isCorrect,
                ]);
            }

            $quiz->update([
                'score' => $score,
                'status' => 'completed',
            ]);

            // Update parent task if needed
            $task = $quiz->task;
            if ($task && $task->status !== 'completed') {
                $task->update(['status' => 'completed']);
            }

            // Update performance records indirectly 
            // Depending on the performance service we might insert into user_activity_logs or similar
            // Assuming UserActivityLog or similar exists
            if (class_exists(\App\Models\UserActivityLog::class)) {
                \App\Models\UserActivityLog::create([
                    'user_id' => $quiz->student_id,
                    'activity_type' => 'study_quiz_completed',
                    'reference_id' => $quiz->id,
                    'metadata' => [
                        'score' => $score,
                        'total' => $quiz->size,
                    ]
                ]);
            }

            // Update student topic performance
            app(\App\Services\PerformanceAggregationService::class)->updateFromQuiz($quiz);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Quiz submitted successfully',
                'data' => [
                    'score' => $score,
                    'total' => $quiz->size,
                ]
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Error submitting quiz: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get the result of a completed study quiz.
     */
    public function getQuizResult($quizId)
    {
        $quiz = StudyQuiz::with([
            'answers.question', 
            'answers.selectedOption', 
            'answers.question.options'
        ])->findOrFail($quizId);

        if ($quiz->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($quiz->status !== 'completed') {
            return response()->json(['message' => 'Quiz is not completed yet'], 400);
        }

        // Format response
        $results = $quiz->answers->map(function ($answer) {
            $question = $answer->question;
            $correctOption = $question ? $question->options->where('is_correct', true)->first() : null;

            return [
                'question_id' => $answer->question_id,
                'question_text' => $question ? $question->question_text : null,
                'is_correct' => $answer->is_correct,
                'selected_option_id' => $answer->selected_option_id,
                'correct_option_id' => $correctOption ? $correctOption->id : null,
                'explanation' => $question ? $question->explanation : null,
                'options' => $question ? $question->options : []
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'quiz' => [
                    'id' => $quiz->id,
                    'score' => $quiz->score,
                    'total' => $quiz->size,
                    'percentage' => $quiz->size > 0 ? round(($quiz->score / $quiz->size) * 100, 2) : 0,
                    'created_at' => $quiz->created_at,
                ],
                'details' => $results
            ]
        ], 200);
    }
}
