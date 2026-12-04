<?php

namespace App\Services\Dashboard;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserActivityLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DashboardService
{
    public function dashboard(): array
    {
        $safeFallback = [
            'total_users' => 0,
            'total_questions' => 0,
            'total_exams' => 0,
            'total_categories' => 0,
            'active_students' => 0,
            'pending_questions' => 0,
            'total_exam_attempts' => 0,
            'completed_attempts' => 0,
            'total_revenue' => 0,
            'active_subscriptions' => 0,
            'recent_activity' => [],
        ];

        try {
            $totalUsers = 0;
            $totalQuestions = 0;
            $totalExams = 0;
            $totalCategories = 0;
            $activeStudents = 0;
            $pendingQuestions = 0;
            $totalAttempts = 0;
            $completedAttempts = 0;
            $totalRevenue = 0;
            $activeSubscriptions = 0;
            $recentActivity = [];

            try {
                $totalUsers = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher']);
                })->count();
                $totalStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
                $totalAdmins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
                $totalEncoders = User::whereHas('role', function ($q) { $q->where('slug', 'encoder'); })->count();
                $totalTeachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
            } catch (\Exception $e) {
                Log::warning('DashboardService - User count failed: ' . $e->getMessage());
            }

            try { $totalQuestions = Question::count(); } catch (\Exception $e) { Log::warning('DashboardService - Question count failed: ' . $e->getMessage()); }
            try { $totalExams = Exam::count(); } catch (\Exception $e) { Log::warning('DashboardService - Exam count failed: ' . $e->getMessage()); }
            try { $activeExams = Exam::where('is_active', true)->count(); } catch (\Exception $e) { $activeExams = $totalExams; }
            try { $totalCategories = ExamCategory::count(); } catch (\Exception $e) { Log::warning('DashboardService - Category count failed: ' . $e->getMessage()); }

            try {
                $activeStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })
                    ->where('is_active', true)->count();
            } catch (\Exception $e) { Log::warning('DashboardService - Active students count failed: ' . $e->getMessage()); }

            try { $pendingQuestions = Question::where('approved', false)->count(); } catch (\Exception $e) { Log::warning('DashboardService - Pending questions count failed: ' . $e->getMessage()); }
            try { $totalAttempts = ExamAttempt::count(); } catch (\Exception $e) { Log::warning('DashboardService - Attempts count failed: ' . $e->getMessage()); }
            try { $completedAttempts = ExamAttempt::where('status', 'completed')->count(); } catch (\Exception $e) { Log::warning('DashboardService - Completed attempts count failed: ' . $e->getMessage()); }

            try {
                if ($this->safeSchemaCheck('student_activity_logs')) {
                    $recentActivity = UserActivityLog::with('user')
                        ->latest()->limit(10)->get()
                        ->map(function ($log) {
                            return [
                                'id' => $log->id ?? 0,
                                'user_name' => $log->user?->name ?? 'Unknown',
                                'activity_type' => $log->activity_type ?? 'unknown',
                                'description' => $log->description ?? $log->activity_description ?? '',
                                'created_at' => $log->created_at?->toISOString() ?? now()->toISOString(),
                            ];
                        })->toArray();
                }
            } catch (\Exception $e) { Log::warning('DashboardService - Recent activity fetch failed: ' . $e->getMessage()); }

            try {
                if ($this->safeSchemaCheck('subscription_payments')) {
                    $totalRevenue = SubscriptionPayment::where('status', 'approved')->sum('amount') ?? 0;
                }
            } catch (\Exception $e) { Log::warning('DashboardService - Revenue calculation failed: ' . $e->getMessage()); }

            try {
                if ($this->safeSchemaCheck('subscriptions')) {
                    $activeSubscriptions = Subscription::where('status', 'active')
                        ->where('end_date', '>', now())->count();
                }
            } catch (\Exception $e) { Log::warning('DashboardService - Active subscriptions count failed: ' . $e->getMessage()); }

            return [
                'total_users' => $totalUsers,
                'total_students' => $totalStudents ?? 0,
                'total_admins' => $totalAdmins ?? 0,
                'total_encoders' => $totalEncoders ?? 0,
                'total_teachers' => $totalTeachers ?? 0,
                'total_questions' => $totalQuestions,
                'total_exams' => $totalExams,
                'active_exams' => $activeExams ?? $totalExams,
                'total_categories' => $totalCategories,
                'active_students' => $activeStudents,
                'pending_questions' => $pendingQuestions,
                'total_exam_attempts' => $totalAttempts,
                'completed_attempts' => $completedAttempts,
                'total_revenue' => round($totalRevenue, 2),
                'active_subscriptions' => $activeSubscriptions,
                'recent_activity' => $recentActivity,
            ];
        } catch (\Exception $e) {
            Log::error('DashboardService - CRITICAL ERROR: ' . $e->getMessage());
            return $safeFallback;
        }
    }

    public function getDashboardStats(): array
    {
        try {
            $now = Carbon::now();
            $startOfThisMonth = $now->copy()->startOfMonth();
            $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
            $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();

            $totalUsers = User::whereHas('role', function ($q) {
                $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher']);
            })->count();
            $usersLastMonth = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher']);
                })
                ->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
            $usersPercentage = $this->calculatePercentageChange($usersLastMonth, $totalUsers - $usersLastMonth);

            $totalQuestions = Question::count();
            $questionsLastMonth = Question::whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
            $questionsPercentage = $this->calculatePercentageChange($questionsLastMonth, $totalQuestions - $questionsLastMonth);

            $activeExams = Exam::where('is_active', true)->count();
            $examsLastMonth = Exam::whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
            $examsPercentage = $this->calculatePercentageChange($examsLastMonth, $activeExams - $examsLastMonth);

            $userGrowth = [];
            for ($i = 5; $i >= 0; $i--) {
                $date = $now->copy()->subMonths($i);
                $count = User::whereHas('role', function ($q) {
                        $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher']);
                    })
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->count();
                $userGrowth[] = ['date' => $date->format('Y-m'), 'count' => $count];
            }

            $totalAttempts = ExamAttempt::count();
            $completedAttempts = ExamAttempt::where('status', 'completed')->count();
            $examCompletionRate = $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 2) : 0;

            $averageScore = ExamAttempt::where('status', 'completed')
                ->whereNotNull('score')->avg('score') ?? 0;

            $totalStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
            $premiumStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })
                ->where('is_premium', true)->count();
            $premiumConversionRate = $totalStudents > 0 ? round(($premiumStudents / $totalStudents) * 100, 2) : 0;

            return [
                'total_users' => ['count' => $totalUsers, 'percentage' => $usersPercentage, 'vs_last_month' => $this->formatPercentage($usersPercentage)],
                'total_questions' => ['count' => $totalQuestions, 'percentage' => $questionsPercentage, 'vs_last_month' => $this->formatPercentage($questionsPercentage)],
                'active_exams' => ['count' => $activeExams, 'percentage' => $examsPercentage, 'vs_last_month' => $this->formatPercentage($examsPercentage)],
                'user_growth' => $userGrowth,
                'exam_completion_rate' => $examCompletionRate,
                'average_score' => round($averageScore, 2),
                'premium_conversion_rate' => $premiumConversionRate,
            ];
        } catch (\Exception $e) {
            Log::error('DashboardService::getDashboardStats - CRITICAL ERROR: ' . $e->getMessage());
            return [
                'total_users' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'total_questions' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'active_exams' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'scholarships' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'user_growth' => [],
                'exam_completion_rate' => 0,
                'average_score' => 0,
                'premium_conversion_rate' => 0,
            ];
        }
    }

    public function getDetailedAnalytics(): array
    {
        $safeFallback = [
            'total_users' => 0,
            'total_revenue' => 0,
            'total_exams' => 0,
            'active_subscriptions' => 0,
            'exam_distribution' => [],
            'user_growth' => [],
            'attempts' => ['daily' => 0, 'weekly' => 0, 'monthly' => 0, 'lifetime' => 0],
            'categories' => [],
        ];

        try {
            $now = Carbon::now();

            if (!$this->checkRequiredTables()) {
                return $safeFallback;
            }

            $stats = $safeFallback;

            try {
                $stats['attempts'] = [
                    'daily' => $this->safeCount(ExamAttempt::whereDate('created_at', $now->toDateString())),
                    'weekly' => $this->safeCount(ExamAttempt::whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()])),
                    'monthly' => $this->safeCount(ExamAttempt::whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])),
                    'lifetime' => $this->safeCount(ExamAttempt::query()),
                ];
            } catch (\Exception $e) {
                Log::warning('DashboardService - Attempt counts failed: ' . $e->getMessage());
            }

            try {
                $categories = ExamCategory::all(['id', 'name']);
                $categoryStats = [];

                // Batch: exams per category
                $examsByCategory = DB::table('exams')
                    ->select('category_id', DB::raw('COUNT(*) as count'))
                    ->groupBy('category_id')
                    ->pluck('count', 'category_id');

                // Batch: questions per category (via exam_questions pivot)
                $questionsByCategory = DB::table('exam_questions')
                    ->join('exams', 'exams.id', '=', 'exam_questions.exam_id')
                    ->select('exams.category_id', DB::raw('COUNT(DISTINCT exam_questions.question_id) as count'))
                    ->groupBy('exams.category_id')
                    ->pluck('count', 'category_id');

                // Batch: attempts per category
                $attemptsByCategory = DB::table('exam_attempts')
                    ->join('exams', 'exams.id', '=', 'exam_attempts.exam_id')
                    ->select('exams.category_id', DB::raw('COUNT(*) as count'))
                    ->groupBy('exams.category_id')
                    ->pluck('count', 'category_id');

                // Batch: unique students per category
                $studentsByCategory = DB::table('exam_attempts')
                    ->join('exams', 'exams.id', '=', 'exam_attempts.exam_id')
                    ->select('exams.category_id', DB::raw('COUNT(DISTINCT exam_attempts.user_id) as count'))
                    ->groupBy('exams.category_id')
                    ->pluck('count', 'category_id');

                foreach ($categories as $category) {
                    $categoryStats[] = [
                        'id' => $category->id,
                        'name' => $category->name ?? 'Unknown',
                        'exam_count' => (int) ($examsByCategory->get($category->id) ?? 0),
                        'question_count' => (int) ($questionsByCategory->get($category->id) ?? 0),
                        'student_engagement' => (int) ($studentsByCategory->get($category->id) ?? 0),
                        'total_attempts' => (int) ($attemptsByCategory->get($category->id) ?? 0),
                    ];
                }

                $stats['categories'] = $categoryStats;
            } catch (\Exception $e) {
                Log::warning('DashboardService - Categories fetch failed: ' . $e->getMessage());
            }

            try {
                $stats['total_exams'] = array_sum(array_column($stats['categories'], 'exam_count'));
                $stats['total_questions'] = array_sum(array_column($stats['categories'], 'question_count'));
                $stats['total_attempts'] = array_sum(array_column($stats['categories'], 'total_attempts'));
            } catch (\Exception $e) {
                Log::warning('DashboardService - Computed totals failed: ' . $e->getMessage());
            }

            return $stats;
        } catch (\Exception $e) {
            Log::error('DashboardService::getDetailedAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            return $safeFallback;
        }
    }

    public function getSettings(): \Illuminate\Support\Collection
    {
        return SystemSetting::all()->pluck('setting_value', 'setting_key');
    }

    public function updateSettings(array $settings): void
    {
        foreach ($settings as $key => $value) {
            SystemSetting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }
    }

    public function userStatistics(): array
    {
        $total = User::count();
        $students = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
        $teachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
        $admins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
        $encoders = User::whereHas('role', function ($q) { $q->where('slug', 'encoder'); })->count();
        $premium = User::where('is_premium', true)->count();

        return [
            'total' => $total,
            'byRole' => [
                'student' => $students,
                'teacher' => $teachers,
                'admin' => $admins,
                'encoder' => $encoders,
            ],
            'premium' => $premium,
        ];
    }

    public function examsByDepartment(): array
    {
        return DB::table('exams')
            ->join('departments', 'exams.department_id', '=', 'departments.id')
            ->select('departments.name as name', DB::raw('count(exams.id) as exam_count'))
            ->whereNull('exams.deleted_at')
            ->groupBy('departments.id', 'departments.name')
            ->get()
            ->toArray();
    }

    public function examsByCategory(): array
    {
        return DB::table('exams')
            ->join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
            ->select('exam_categories.name as name', DB::raw('count(exams.id) as exam_count'))
            ->whereNull('exams.deleted_at')
            ->groupBy('exam_categories.id', 'exam_categories.name')
            ->get()
            ->toArray();
    }

    public function getRecentActivity(): array
    {
        try {
            if (!$this->safeSchemaCheck('student_activity_logs')) {
                return [];
            }

            $logs = UserActivityLog::with('user')->latest()->paginate(10);

            return $logs->map(function ($log) {
                return [
                    'id' => $log->id ?? 0,
                    'user_name' => $log->user?->name ?? 'System',
                    'description' => $log->activity_description ?? $log->description ?? '',
                    'activity_type' => $log->activity_type ?? 'unknown',
                    'created_at' => $log->created_at?->toISOString() ?? now()->toISOString(),
                    'status' => 'success',
                ];
            })->toArray();
        } catch (\Exception $e) {
            Log::error('DashboardService::getRecentActivity - CRITICAL ERROR: ' . $e->getMessage());
            return [];
        }
    }

    public function getCareerAnalytics(): array
    {
        return [
            'total_cvs' => 0,
            'total_preferences' => 0,
            'cv_activity_trends' => [],
            'top_career_categories' => [],
            'summary' => ['active_profiles' => 0, 'market_interest' => 0, 'completion_rate' => 0],
        ];
    }

    private function checkRequiredTables(): bool
    {
        try {
            $requiredTables = ['exams', 'exam_attempts', 'exam_categories', 'questions'];
            foreach ($requiredTables as $table) {
                if (!Schema::hasTable($table)) {
                    Log::error("Required table missing: {$table}");
                    return false;
                }
            }
            return true;
        } catch (\Exception $e) {
            Log::error('Error checking tables: ' . $e->getMessage());
            return false;
        }
    }

    private function safeCount($query): int
    {
        try {
            return $query->count();
        } catch (\Exception $e) {
            Log::warning('Count query failed: ' . $e->getMessage());
            return 0;
        }
    }

    private function safeSchemaCheck(string $table, ?string $column = null): bool
    {
        try {
            if (!Schema::hasTable($table)) return false;
            if ($column !== null && !Schema::hasColumn($table, $column)) return false;
            return true;
        } catch (\Exception $e) {
            Log::warning("DashboardService - Schema check failed for table: {$table}, column: {$column}: " . $e->getMessage());
            return false;
        }
    }

    private function calculatePercentageChange($lastMonthCount, $currentMonthCount): float|int
    {
        if ($lastMonthCount == 0) {
            return $currentMonthCount > 0 ? 100 : 0;
        }
        return round((($currentMonthCount - $lastMonthCount) / $lastMonthCount) * 100, 2);
    }

    private function formatPercentage($percentage): string
    {
        $sign = $percentage >= 0 ? '+' : '';
        return $sign . number_format($percentage, 2) . '%';
    }
}
