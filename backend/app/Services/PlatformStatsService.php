<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Platform-wide counters shown on the public homepage hero stats.
 */
class PlatformStatsService
{
    /** @var list<string> */
    private const HIDDEN_CATEGORY_SLUGS = ['quiz', 'realexam', 'real-exam', 'daily-quiz'];

    /**
     * @return array{
     *   total_exams: int,
     *   total_questions: int,
     *   total_categories: int,
     *   total_students: int
     * }
     */
    public function getStats(): array
    {
        return Cache::remember('api_platform_stats', 300, function () {
            $totalExams = Exam::query()
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->whereHas('category', function ($q) {
                    $q->whereNotIn('slug', self::HIDDEN_CATEGORY_SLUGS);
                })
                ->count();

            $totalCategories = ExamCategory::query()
                ->whereNotIn('slug', self::HIDDEN_CATEGORY_SLUGS)
                ->whereHas('exams', function ($q) {
                    $q->whereNull('deleted_at')->where('is_active', true);
                })
                ->count();

            $totalQuestions = (int) DB::table('exam_questions')
                ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                ->join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
                ->whereNull('exams.deleted_at')
                ->where('exams.is_active', true)
                ->whereNotIn('exam_categories.slug', self::HIDDEN_CATEGORY_SLUGS)
                ->distinct()
                ->count('exam_questions.question_id');

            $totalStudents = User::query()
                ->where('is_active', true)
                ->whereHas('role', function ($q) {
                    $q->where('slug', 'student');
                })
                ->count();

            return [
                'total_exams' => $totalExams,
                'total_questions' => $totalQuestions,
                'total_categories' => $totalCategories,
                'total_students' => $totalStudents,
            ];
        });
    }
}
