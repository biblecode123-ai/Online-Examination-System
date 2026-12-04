<?php

namespace App\Providers;

use App\Models\Department;
use App\Models\College;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Leaderboard;
use App\Models\Question;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class CacheServiceProvider extends ServiceProvider
{
    private string $prefix;

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->prefix = 'ofijan_' . config('app.env', 'production') . '_';
        $this->registerCacheMacros();
    }

    protected function registerCacheMacros(): void
    {
        $prefix = $this->prefix;

        // ============================================================
        // EXAM CACHING
        // ============================================================
        Cache::macro('rememberExams', function ($categoryId = null, $limit = 15, $ttl = 3600) use ($prefix) {
            $cacheKey = $prefix . 'exams:' . ($categoryId ?? 'all');

            return Cache::remember($cacheKey, $ttl, function () use ($categoryId, $limit) {
                $query = Exam::with(['category', 'creator']);

                if ($categoryId) {
                    $query->where('category_id', $categoryId);
                }

                return $query->orderBy('created_at', 'desc')
                    ->limit($limit)
                    ->get();
            });
        });

        Cache::macro('rememberExamWithQuestions', function ($examId, $ttl = 1800) use ($prefix) {
            $cacheKey = $prefix . "exam:{$examId}:with_questions";

            return Cache::remember($cacheKey, $ttl, function () use ($examId) {
                return Exam::with([
                    'category',
                    'creator',
                    'questions.options',
                ])->find($examId);
            });
        });

        // ============================================================
        // LEADERBOARD CACHING
        // ============================================================
        Cache::macro('rememberLeaderboard', function ($type = 'all_time', $limit = 100, $ttl = 1800) use ($prefix) {
            $cacheKey = $prefix . "leaderboard:{$type}:{$limit}";

            return Cache::remember($cacheKey, $ttl, function () use ($type, $limit) {
                return Leaderboard::with(['student', 'exam'])
                    ->where('leaderboard_type', $type)
                    ->orderBy('score', 'desc')
                    ->orderBy('time_taken', 'asc')
                    ->limit($limit)
                    ->get();
            });
        });

        // ============================================================
        // DASHBOARD STATS CACHING
        // ============================================================
        Cache::macro('rememberDashboardStats', function ($ttl = 600) use ($prefix) {
            return Cache::remember($prefix . 'dashboard:stats', $ttl, function () {
                return [
                    'total_users' => User::count(),
                    'total_questions' => Question::count(),
                    'total_exams' => Exam::count(),
                    'total_categories' => ExamCategory::count(),
                    'active_students' => User::where('role', 'student')->count(),
                    'active_questions' => Question::where('approved', true)->count(),
                    'pending_questions' => Question::where('approved', false)->count(),
                ];
            });
        });

        // ============================================================
        // STATIC DATA CACHING (Departments, Colleges, Roles)
        // ============================================================
        Cache::macro('rememberDepartments', function ($ttl = 3600) use ($prefix) {
            return Cache::remember($prefix . 'departments:all', $ttl, function () {
                return Department::orderBy('name', 'asc')->with(['college'])->get();
            });
        });

        Cache::macro('rememberColleges', function ($ttl = 3600) use ($prefix) {
            return Cache::remember($prefix . 'colleges:all', $ttl, function () {
                return College::orderBy('name', 'asc')->get();
            });
        });

        Cache::macro('rememberExamCategories', function ($ttl = 1800) use ($prefix) {
            return Cache::remember($prefix . 'exam_categories:all', $ttl, function () {
                return ExamCategory::orderBy('name', 'asc')->get();
            });
        });

        Cache::macro('rememberRoles', function ($ttl = 7200) use ($prefix) {
            if (!Schema::hasTable('roles')) {
                return collect();
            }
            return Cache::remember($prefix . 'roles:all', $ttl, function () {
                return Role::all();
            });
        });

        Cache::macro('rememberPlatformStats', function ($ttl = 300) use ($prefix) {
            return Cache::remember($prefix . 'platform_stats', $ttl, function () {
                return [
                    'total_users' => User::count(),
                    'total_exams' => Exam::count(),
                    'total_questions' => Question::count(),
                    'total_departments' => Department::count(),
                    'total_colleges' => College::count(),
                ];
            });
        });

        // ============================================================
        // USER CACHING
        // ============================================================
        Cache::macro('rememberUser', function ($userId, $ttl = 300) use ($prefix) {
            return Cache::remember($prefix . "user:{$userId}", $ttl, function () use ($userId) {
                return User::with(['roles'])->find($userId);
            });
        });

        Cache::macro('rememberUserRole', function ($userId, $ttl = 300) use ($prefix) {
            return Cache::remember($prefix . "user_role:{$userId}", $ttl, function () use ($userId) {
                $user = User::find($userId);
                return $user ? $user->role : null;
            });
        });

        // ============================================================
        // CACHE INVALIDATION
        // ============================================================
        Cache::macro('invalidateExamCache', function ($examId = null) use ($prefix) {
            Cache::forget($prefix . 'dashboard:stats');
            Cache::forget($prefix . 'platform_stats');

            if ($examId) {
                Cache::forget($prefix . "exam:{$examId}:with_questions");
            }

            Cache::forget($prefix . 'exams:all');
            // Clear all category-specific exam caches
            $keys = Cache::get($prefix . 'exam_cache_keys', []);
            foreach ($keys as $key) {
                Cache::forget($key);
            }
        });

        Cache::macro('invalidateLeaderboardCache', function ($type = null) use ($prefix) {
            $types = $type ? [$type] : ['daily', 'weekly', 'monthly', 'all_time', 'exam_specific'];

            foreach ($types as $lbType) {
                foreach ([10, 50, 100] as $limit) {
                    Cache::forget($prefix . "leaderboard:{$lbType}:{$limit}");
                }
            }
        });

        Cache::macro('invalidateDepartmentCache', function () use ($prefix) {
            Cache::forget($prefix . 'departments:all');
            Cache::forget($prefix . 'platform_stats');
        });

        Cache::macro('invalidateCollegeCache', function () use ($prefix) {
            Cache::forget($prefix . 'colleges:all');
            Cache::forget($prefix . 'platform_stats');
        });

        Cache::macro('invalidateUserCache', function ($userId) use ($prefix) {
            Cache::forget($prefix . "user:{$userId}");
            Cache::forget($prefix . "user_role:{$userId}");
        });
    }
}
