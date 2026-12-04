<?php

namespace App\Http\Controllers;

use App\Services\StudentPerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class StudentPerformanceController extends Controller
{
    private StudentPerformanceService $performanceService;

    public function __construct(StudentPerformanceService $performanceService)
    {
        $this->performanceService = $performanceService;
    }

    public function getMyPerformance(): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        try {
            $data = $this->performanceService->getPerformance($user->id);

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch performance: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getStudentPerformance(int $studentId): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        if (!$user->hasRole('admin') && !$user->hasRole('teacher')) {
            return response()->json([
                'success' => false,
                'message' => 'Admin or teacher access required',
            ], 403);
        }

        try {
            $data = $this->performanceService->getPerformance($studentId);

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch student performance: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getMyChallengeQuestions(string $mode = 'weak_topics'): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        if (!in_array($mode, ['global', 'weak_topics', 'mixed'])) {
            $mode = 'weak_topics';
        }

        try {
            $challengeQuestions = $this->performanceService->getChallengeQuestions($user->id, $mode);

            return response()->json([
                'success' => true,
                'data' => [
                    'mode' => $mode,
                    'challenge_questions' => $challengeQuestions,
                    'total_questions' => count($challengeQuestions),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch challenge questions: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function searchMyTopicPerformance(): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        $searchTerm = request('q', '');
        
        if (strlen($searchTerm) < 2) {
            return response()->json([
                'success' => false,
                'message' => 'Search term must be at least 2 characters',
            ], 400);
        }

        try {
            $results = $this->performanceService->searchTopicPerformance($user->id, $searchTerm);

            return response()->json([
                'success' => true,
                'data' => [
                    'search_term' => $searchTerm,
                    'results' => $results,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to search topics: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getQuestionTypeAnalysis(): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        try {
            $data = $this->performanceService->getPerformance($user->id);

            return response()->json([
                'success' => true,
                'data' => $data['question_type_analysis'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch question type analysis: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getPerformanceOverview(): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $performances = \App\Models\StudentTopicPerformance::where('student_id', $user->id)->get();
        $totalQuestions = $performances->sum('total_questions');
        $correctAnswers = $performances->sum('correct_answers');
        $wrongAnswers = $performances->sum('wrong_answers');
        $masteryScore = $performances->avg('mastery_score') ?? 0;

        return response()->json([
            'success' => true,
            'data' => [
                'total_questions' => $totalQuestions,
                'correct_answers' => $correctAnswers,
                'wrong_answers' => $wrongAnswers,
                'mastery_score' => round($masteryScore, 2)
            ]
        ]);
    }

    public function getPerformanceTopics(): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $topics = \App\Models\StudentTopicPerformance::with('topic')
            ->where('student_id', $user->id)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $topics
        ]);
    }
}
