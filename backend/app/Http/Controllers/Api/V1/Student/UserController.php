<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\Common\UserController as CommonUserController;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class UserController extends CommonUserController
{
    /**
     * Student dashboard endpoint.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function studentDashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $totalExams = \App\Models\ExamAttempt::where('user_id', $user->id)->count();
        $totalPoints = \App\Models\ExamAttempt::where('user_id', $user->id)->sum('score');
        $gamingPoints = $totalPoints * 10;

        // Calculate rank based on total points compared to all users
        $rank = \App\Models\ExamAttempt::select('user_id')
            ->selectRaw('SUM(score) as total_score')
            ->groupBy('user_id')
            ->having('total_score', '>', $totalPoints)
            ->count() + 1;

        return response()->json([
            'stats' => [
                'member_since' => $user->created_at?->format('M Y') ?? 'Jan 2026',
                'total_exams' => $totalExams,
                'gaming_points' => $gamingPoints,
                'current_rank' => $rank,
            ],
            'recent_attempts' => \App\Models\ExamAttempt::where('user_id', $user->id)
                ->with('exam')
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn($a) => [
                    'id' => $a->id,
                    'exam_name' => $a->exam?->name ?? 'Unknown',
                    'score' => $a->score,
                    'total' => $a->total_questions,
                    'completed_at' => $a->created_at?->toISOString(),
                ]),
            'user' => $user,
        ]);
    }
}
