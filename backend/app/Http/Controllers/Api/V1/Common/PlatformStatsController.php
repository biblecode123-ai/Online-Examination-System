<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\StudentTestimonial;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class PlatformStatsController extends BaseController
{
    public function index(): JsonResponse
    {
        $activeStudents = User::count();

        $avgScore = ExamAttempt::whereNotNull('score')->avg('score');
        $successRate = $avgScore ? round($avgScore, 1) . '%' : '95%';

        $examsAvailable = Exam::where('is_active', true)->count();

        $avgRating = StudentTestimonial::where('is_approved', true)->avg('rating');
        $studentRating = $avgRating ? number_format($avgRating, 1) : '4.9';

        return response()->json([
            'active_students' => $activeStudents,
            'success_rate' => $successRate,
            'exams_available' => $examsAvailable,
            'student_rating' => $studentRating,
        ]);
    }
}
