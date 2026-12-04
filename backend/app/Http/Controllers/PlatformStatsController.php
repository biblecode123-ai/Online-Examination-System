<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\StudentTestimonial;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PlatformStatsController extends Controller
{
    public function index(): JsonResponse
    {
        $stats = Cache::remember(
            'ofijan_' . config('app.env', 'production') . '_platform_stats',
            300,
            function () {
                $activeStudents = User::count();
                $avgScore = ExamAttempt::whereNotNull('score')->avg('score');
                $examsAvailable = Exam::where('is_active', true)->count();
                $avgRating = StudentTestimonial::where('is_approved', true)->avg('rating');

                return [
                    'active_students' => $activeStudents,
                    'success_rate' => $avgScore ? round($avgScore, 1) . '%' : '95%',
                    'exams_available' => $examsAvailable,
                    'student_rating' => $avgRating ? number_format($avgRating, 1) : '4.9',
                ];
            }
        );

        return response()->json($stats)
            ->header('Cache-Control', 'public, max-age=300, s-maxage=300');
    }
}
