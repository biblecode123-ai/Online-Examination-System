<?php

namespace App\Services;

use App\Http\Resources\ExamCategoryResource;
use App\Http\Resources\StudentTestimonialResource;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\StudentTestimonial;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Builds the public homepage payload in one cached query batch
 * (replaces six separate API calls from the Next.js frontend).
 */
class HomepageService
{
    private PlatformStatsService $platformStats;

    public function __construct(PlatformStatsService $platformStats)
    {
        $this->platformStats = $platformStats;
    }

    public function getBundle(): array
    {
        return Cache::remember('api_homepage_bundle', 60, function () {
            return [
                'stats' => $this->platformStats->getStats(),
                'categories' => $this->getCategories(),
                'exams' => $this->getPublicExams(),
                'most_attempted_exams' => $this->getMostAttemptedExams(),
                'testimonials' => $this->getPublishedTestimonials(),
                'departments' => $this->getDepartments(),
            ];
        });
    }

    /**
     * Top exams by real completed-attempt count for the "Most Attempted"
     * homepage section. Attempts are counted from exam_attempts (completed
     * only, soft-delete aware), so the ranking reflects what students actually
     * attempt — never the API's newest-first order.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getMostAttemptedExams(int $limit = 5): array
    {
        // Filter + rank in PHP after the aggregate so the query never depends
        // on HAVING against a withCount alias (fragile across MySQL modes).
        // A few hundred active exams max — negligible cost.
        $exams = Exam::query()
            ->with(['category:id,name,slug'])
            ->withCount('questions')
            ->whereHas('category', function ($q) {
                $q->whereNotIn('slug', ['quiz', 'daily-quiz']);
            })
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->withCount(['examAttempts as attempts_count' => function ($query) {
                $query->where('status', 'completed')
                    ->whereNull('deleted_at');
            }])
            ->orderByDesc('created_at')
            ->limit(300)
            ->get()
            ->filter(fn (Exam $exam) => $exam->attempts_count > 0)
            ->sortByDesc('attempts_count')
            ->take($limit)
            ->values();

        return $exams->map(function (Exam $exam) {
            return [
                'id' => $exam->id,
                'name' => $exam->exam_title,
                'exam_title' => $exam->exam_title,
                'total_time' => $exam->total_time,
                'duration' => $exam->total_time,
                'category' => $exam->category ? [
                    'id' => $exam->category->id,
                    'name' => $exam->category->name,
                    'category_name' => $exam->category->name,
                    'slug' => $exam->category->slug,
                ] : null,
                'category_name' => $exam->category?->name,
                'attempt_count' => $exam->attempts_count,
                'question_count' => $exam->questions_count,
                'total_questions' => $exam->questions_count,
                'is_premium' => false,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getCategories(): array
    {
        $categories = ExamCategory::query()
            ->whereNotIn('slug', ['quiz', 'realexam', 'real-exam', 'daily-quiz'])
            ->whereHas('exams', function ($query) {
                $query->whereNull('deleted_at');
            })
            ->withCount(['exams', 'exams as active_exams' => function ($query) {
                $query->where('is_active', true);
            }])
            ->orderByDesc('exams_count')
            ->limit(12)
            ->get();

        $questionCounts = Cache::remember('category_question_counts', 300, function () {
            return DB::table('exam_questions')
                ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                ->whereNull('exams.deleted_at')
                ->select('exams.category_id', DB::raw('count(DISTINCT exam_questions.question_id) as total'))
                ->groupBy('exams.category_id')
                ->pluck('total', 'exams.category_id');
        });

        $categories->each(function ($category) use ($questionCounts) {
            $category->exam_count = $category->exams_count;
            $category->question_count = $questionCounts[$category->id] ?? 0;
            $category->total_questions = $category->question_count;
        });

        return ExamCategoryResource::collection($categories)->resolve();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getPublicExams(): array
    {
        $exams = Exam::query()
            ->with(['category:id,name,slug'])
            ->withCount('questions')
            ->whereHas('category', function ($q) {
                $q->whereNotIn('slug', ['quiz', 'daily-quiz']);
            })
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return $exams->map(function (Exam $exam) {
            return [
                'id' => $exam->id,
                'name' => $exam->exam_title,
                'exam_title' => $exam->exam_title,
                'total_time' => $exam->total_time,
                'duration' => $exam->total_time,
                'category' => $exam->category ? [
                    'id' => $exam->category->id,
                    'name' => $exam->category->name,
                    'category_name' => $exam->category->name,
                    'slug' => $exam->category->slug,
                ] : null,
                'category_name' => $exam->category?->name,
                'question_count' => $exam->questions_count,
                'total_questions' => $exam->questions_count,
                'total_questions_count' => $exam->questions_count,
                'has_gaming_mode' => $exam->category && $exam->category->slug === 'quiz',
                'is_premium' => false,
                'created_at' => $exam->created_at,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getPublishedTestimonials(): array
    {
        $testimonials = StudentTestimonial::query()
            ->with(['student:id,name,avatar'])
            ->approved()
            ->orderByDesc('is_featured')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        return StudentTestimonialResource::collection($testimonials)->resolve();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getDepartments(): array
    {
        return Department::query()
            ->with(['college:id,name'])
            ->withCount('exams')
            ->orderBy('name')
            ->get()
            ->map(function (Department $dept) {
                return [
                    'id' => $dept->id,
                    'name' => $dept->name,
                    'college_id' => $dept->college_id,
                    'college' => $dept->college ? ['id' => $dept->college->id, 'name' => $dept->college->name] : null,
                    'exams_count' => $dept->exams_count,
                ];
            })
            ->values()
            ->all();
    }
}
