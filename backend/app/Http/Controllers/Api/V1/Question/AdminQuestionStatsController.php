<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\QuestionStatisticsService;
use App\Models\Question;
use App\Models\QuestionStat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminQuestionStatsController extends BaseController
{
    public function __construct(
        protected QuestionStatisticsService $statsService
    ) {}

    /**
     * GET /api/v1/admin/questions/{questionId}/stats
     * Returns full admin-facing stats for a question.
     */
    public function getQuestionStats(Request $request, int $questionId): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'admin') {
            return $this->forbiddenResponse('Admin access required');
        }

        $stats = $this->statsService->getAdminStats($questionId);

        if (!$stats) {
            return $this->notFoundResponse('No statistics found for this question');
        }

        return $this->successResponse($stats, 'Question stats retrieved');
    }

    /**
     * GET /api/v1/admin/questions/stats/overview
     * Returns aggregated stats overview across all questions.
     */
    public function getOverview(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'admin') {
            return $this->forbiddenResponse('Admin access required');
        }

        $totalQuestions = Question::count();
        $totalStats = QuestionStat::count();
        $questionsWithAttempts = QuestionStat::where('total_attempts', '>', 0)->count();

        $difficultyBreakdown = [
            'very_easy' => QuestionStat::where('difficulty_level', 'very easy')->count(),
            'easy' => QuestionStat::where('difficulty_level', 'easy')->count(),
            'medium' => QuestionStat::where('difficulty_level', 'medium')->count(),
            'hard' => QuestionStat::where('difficulty_level', 'hard')->count(),
            'very_hard' => QuestionStat::where('difficulty_level', 'very hard')->count(),
        ];

        $confidenceBreakdown = [
            'high' => QuestionStat::where('confidence_score', 'high')->count(),
            'medium' => QuestionStat::where('confidence_score', 'medium')->count(),
            'low' => QuestionStat::where('confidence_score', 'low')->count(),
        ];

        $totalAttempts = QuestionStat::sum('total_attempts');
        $totalHints = QuestionStat::sum('hint_used_count');
        $totalAi = QuestionStat::sum('ai_explanation_count');
        $totalBookmarks = QuestionStat::sum('bookmark_count');
        $totalReports = QuestionStat::sum('report_count');

        return $this->successResponse([
            'total_questions' => $totalQuestions,
            'questions_with_stats' => $totalStats,
            'questions_with_attempts' => $questionsWithAttempts,
            'total_attempts' => $totalAttempts,
            'difficulty_breakdown' => $difficultyBreakdown,
            'confidence_breakdown' => $confidenceBreakdown,
            'total_hints_used' => $totalHints,
            'total_ai_explanations' => $totalAi,
            'total_bookmarks' => $totalBookmarks,
            'total_reports' => $totalReports,
        ], 'Stats overview retrieved');
    }

    /**
     * GET /api/v1/admin/questions/stats/hardest
     * Returns the hardest questions (lowest difficulty score).
     */
    public function getHardestQuestions(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'admin') {
            return $this->forbiddenResponse('Admin access required');
        }

        $hardest = QuestionStat::where('total_attempts', '>', 0)
            ->orderBy('difficulty_score', 'asc')
            ->limit(20)
            ->with(['question:id,question_text,topic_id', 'question.topic:id,topic_name'])
            ->get()
            ->map(function ($stat) {
                return [
                    'question_id' => $stat->question_id,
                    'question_text' => $stat->question?->question_text,
                    'topic' => $stat->question?->topic?->topic_name,
                    'total_attempts' => $stat->total_attempts,
                    'difficulty_score' => $stat->difficulty_score,
                    'difficulty_level' => $stat->difficulty_level,
                    'confidence' => $stat->confidence_score,
                ];
            });

        return $this->successResponse($hardest, 'Hardest questions retrieved');
    }
}
