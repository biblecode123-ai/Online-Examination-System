<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\ApiResponseTrait;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Models\ExamCategory;
use App\Models\ExamAttempt;
use App\Models\UserActivityLog;
use App\Models\Topic;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;

class AdminController extends Controller
{
    use ApiResponseTrait;

    /**
     * Get user statistics by role and status.
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function userStatistics()
    {
        try {
            $total = User::count();

            $roleCounts = User::whereHas('role', function ($q) {
                $q->whereIn('slug', ['student', 'teacher', 'admin', 'encoder', 'promoter']);
            })
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->select('roles.slug', DB::raw('COUNT(*) as count'))
                ->groupBy('roles.slug')
                ->pluck('count', 'slug');

            $students = $roleCounts->get('student', 0);
            $teachers = $roleCounts->get('teacher', 0);
            $admins = $roleCounts->get('admin', 0);
            $encoders = $roleCounts->get('encoder', 0);
            $promoters = $roleCounts->get('promoter', 0);
            $premium = User::where('is_premium', true)->count();
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'byRole' => [
                        'student' => $students,
                        'teacher' => $teachers,
                        'admin' => $admins,
                        'encoder' => $encoders,
                        'promoter' => $promoters,
                    ],
                    'premium' => $premium
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::userStatistics error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user statistics'
            ], 500);
        }
    }

    /**
     * Get platform settings.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSettings()
    {
        try {
            $settings = SystemSetting::all()->pluck('setting_value', 'setting_key');
            
            return response()->json($settings);
        } catch (\Exception $e) {
            \Log::error('AdminController::getSettings error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load settings',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Update platform settings.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateSettings(Request $request)
    {
        $settings = $request->all();
        
        foreach ($settings as $key => $value) {
            SystemSetting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully'
        ]);
    }

    /**
     * Get number of exams per department for dashboard charts.
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function examsByDepartment()
    {
        try {
            $stats = DB::table('exams')
                ->join('departments', 'exams.department_id', '=', 'departments.id')
                ->select('departments.name as name', DB::raw('count(exams.id) as exam_count'))
                ->whereNull('exams.deleted_at')
                ->groupBy('departments.id', 'departments.name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            Log::error('Dashboard: Exams by department failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'data' => [],
                'message' => 'Failed to fetch department distribution'
            ]);
        }
    }

    /**
     * Get number of exams per category for dashboard charts.
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function examsByCategory()
    {
        try {
            $stats = DB::table('exams')
                ->join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
                ->select('exam_categories.name as name', DB::raw('count(exams.id) as exam_count'))
                ->whereNull('exams.deleted_at')
                ->groupBy('exam_categories.id', 'exam_categories.name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            Log::error('Dashboard: Exams by category failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'data' => [],
                'message' => 'Failed to fetch category distribution'
            ]);
        }
    }

    /**
     * Admin dashboard endpoint with comprehensive safety.
     * PRODUCTION SAFETY: Always returns 200 OK with safe fallback data.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function dashboard()
    {
        // Safe fallback data structure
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
            'lifetime_revenue' => 0,
            'revenue_by_month' => [],
            'active_subscriptions' => 0,
            'recent_activity' => [],
        ];
        
        try {
            // Initialize all values with safe defaults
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
            
            // Get counts with individual safety wrappers
            try {
                // Single query for all role counts
                $roleCounts = DB::table('users')
                    ->join('roles', 'users.role_id', '=', 'roles.id')
                    ->whereIn('roles.slug', ['student', 'admin', 'encoder', 'teacher', 'promoter'])
                    ->select('roles.slug', DB::raw('COUNT(*) as count'))
                    ->groupBy('roles.slug')
                    ->pluck('count', 'slug');

                $totalUsers = (int) $roleCounts->sum();
                $totalStudents = (int) $roleCounts->get('student', 0);
                $totalAdmins = (int) $roleCounts->get('admin', 0);
                $totalEncoders = (int) $roleCounts->get('encoder', 0);
                $totalTeachers = (int) $roleCounts->get('teacher', 0);
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - User count failed: ' . $e->getMessage());
            }
            
            try {
                $totalQuestions = Question::count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Question count failed: ' . $e->getMessage());
            }
            
            try {
                $totalExams = Exam::count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Exam count failed: ' . $e->getMessage());
            }

            try {
                $activeExams = Exam::where('is_active', true)->count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Active exams count failed: ' . $e->getMessage());
                $activeExams = $totalExams; // Fallback
            }
            
            try {
                $totalCategories = ExamCategory::count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Category count failed: ' . $e->getMessage());
            }
            
            try {
                $activeStudents = User::whereHas('role', function ($q) {
                        $q->where('slug', 'student');
                    })
                    ->where('is_active', true)
                    ->count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Active students count failed: ' . $e->getMessage());
            }
            
            try {
                $pendingQuestions = Question::where('approved', false)->count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Pending questions count failed: ' . $e->getMessage());
            }
            
            try {
                $totalAttempts = ExamAttempt::count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Attempts count failed: ' . $e->getMessage());
            }
            
            try {
                $completedAttempts = ExamAttempt::where('status', 'completed')->count();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Completed attempts count failed: ' . $e->getMessage());
            }

            // Get recent activity with safety
            try {
                if ($this->safeSchemaCheck('student_activity_logs')) {
                    $recentActivity = UserActivityLog::with('user')
                        ->latest()
                        ->limit(10)
                        ->get()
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
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Recent activity fetch failed: ' . $e->getMessage());
            }

            // Calculate revenue from approved payments only
            try {
                if ($this->safeSchemaCheck('subscription_payments')) {
                    $totalRevenue = SubscriptionPayment::where('status', 'approved')
                        ->sum('amount') ?? 0;
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Revenue calculation failed: ' . $e->getMessage());
            }

            // Revenue by Month (12-month trend)
            $revenueByMonth = [];
            try {
                if ($this->safeSchemaCheck('subscription_payments')) {
                    $now = Carbon::now();
                    $rawRevenue = SubscriptionPayment::select(
                        DB::raw('YEAR(created_at) as yr'),
                        DB::raw('MONTH(created_at) as mo'),
                        DB::raw('COALESCE(SUM(amount), 0) as amt')
                    )
                        ->where('status', 'approved')
                        ->where('created_at', '>=', $now->copy()->subMonths(11)->startOfMonth())
                        ->groupBy('yr', 'mo')
                        ->orderBy('yr')
                        ->orderBy('mo')
                        ->get()
                        ->keyBy(fn ($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

                    for ($i = 11; $i >= 0; $i--) {
                        $date = $now->copy()->subMonths($i);
                        $key = $date->format('Y-m');
                        $row = $rawRevenue->get($key);
                        $revenueByMonth[] = [
                            'month' => $date->format('M'),
                            'year' => $date->format('Y'),
                            'amount' => round($row ? (float) $row->amt : 0, 2),
                        ];
                    }
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Revenue by month failed: ' . $e->getMessage());
            }

            // Lifetime revenue (all-time approved payments)
            $lifetimeRevenue = $totalRevenue;

            // Count active subscriptions with safety
            try {
                if ($this->safeSchemaCheck('subscriptions')) {
                    $activeSubscriptions = Subscription::where('status', 'active')
                        ->where('end_date', '>', now())
                        ->count();
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Active subscriptions count failed: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'total_users' => $totalUsers,
                    'total_students' => $totalStudents ?? 0,
                    'total_admins' => $totalAdmins ?? 0,
                    'total_encoders' => $totalEncoders ?? 0,
                    'total_teachers' => $totalTeachers ?? 0,
                    'total_questions' => $totalQuestions,
                    'total_exams' => $totalExams,
                    'active_exams' => $activeExams,
                    'total_categories' => $totalCategories,
                    'active_students' => $activeStudents,
                    'pending_questions' => $pendingQuestions,
                    'total_exam_attempts' => $totalAttempts,
                    'completed_attempts' => $completedAttempts,
                    'total_revenue' => round($totalRevenue, 2),
                    'lifetime_revenue' => round($lifetimeRevenue, 2),
                    'revenue_by_month' => $revenueByMonth,
                    'active_subscriptions' => $activeSubscriptions,
                    'recent_activity' => $recentActivity,
                ]
            ], 200);
            
        } catch (\Exception $e) {
            // CRITICAL: Log error but return 200 OK with safe fallback
            // NEVER return 500 in production analytics
            Log::error('AdminController::dashboard - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => true,
                'data' => $safeFallback,
                'message' => 'Dashboard data retrieved with fallback values',
                'warning' => 'Some dashboard metrics could not be calculated'
            ], 200);
        }
    }

    /**
     * Get dashboard statistics with percentage change vs last month.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDashboardStats()
    {
        try {
            $now = Carbon::now();
            $startOfThisMonth = $now->copy()->startOfMonth();
            $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
            $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();

            // Total Users - include all roles (single query)
            $totalUsers = User::whereHas('role', function ($q) {
                $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
            })->count();
            $usersLastMonth = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
                })
                ->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])
                ->count();
            $usersPercentage = $this->calculatePercentageChange($usersLastMonth, $totalUsers - $usersLastMonth);

            // Total Questions (single query for current + last month)
            $questionStats = DB::table('questions')
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN 1 ELSE 0 END) as last_month', [$startOfLastMonth, $endOfLastMonth])
                ->first();
            $totalQuestions = (int) $questionStats->total;
            $questionsLastMonth = (int) $questionStats->last_month;
            $questionsPercentage = $this->calculatePercentageChange($questionsLastMonth, $totalQuestions - $questionsLastMonth);

            // Active Exams (single query for current + last month)
            $examStats = DB::table('exams')
                ->whereNull('deleted_at')
                ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active, SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN 1 ELSE 0 END) as last_month', [$startOfLastMonth, $endOfLastMonth])
                ->first();
            $activeExams = (int) $examStats->active;
            $examsLastMonth = (int) $examStats->last_month;
            $examsPercentage = $this->calculatePercentageChange($examsLastMonth, $activeExams - $examsLastMonth);

            // Active Scholarships (Removed)
            $activeScholarships = 0;
            $scholarshipsLastMonth = 0;
            $scholarshipsPercentage = 0;

            // Additional stats
            $sixMonthsAgo = $now->copy()->subMonths(5)->startOfMonth();
            $recentUserDates = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
                })
                ->where('created_at', '>=', $sixMonthsAgo)
                ->select('created_at')
                ->get()
                ->groupBy(fn ($u) => $u->created_at->format('Y-m'));

            $userGrowth = [];
            for ($i = 5; $i >= 0; $i--) {
                $date = $now->copy()->subMonths($i);
                $monthKey = $date->format('Y-m');
                $userGrowth[] = [
                    'date' => $monthKey,
                    'count' => isset($recentUserDates[$monthKey]) ? $recentUserDates[$monthKey]->count() : 0,
                ];
            }

            // Exam completion rate and average score (single query)
            $attemptStats = ExamAttempt::selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                AVG(CASE WHEN status = ? AND score IS NOT NULL THEN score END) as avg_score
            ', ['completed', 'completed'])->first();

            $totalAttempts = (int) $attemptStats->total;
            $completedAttempts = (int) ($attemptStats->completed ?? 0);
            $examCompletionRate = $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 2) : 0;
            $averageScore = round($attemptStats->avg_score ?? 0, 2);

            // Premium conversion rate
            $premiumStats = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN is_premium = 1 THEN 1 ELSE 0 END) as premium')
                ->first();

            $totalStudents = (int) $premiumStats->total;
            $premiumStudents = (int) ($premiumStats->premium ?? 0);
            $premiumConversionRate = $totalStudents > 0 ? round(($premiumStudents / $totalStudents) * 100, 2) : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'total_users' => [
                        'count' => $totalUsers,
                        'percentage' => $usersPercentage,
                        'vs_last_month' => $this->formatPercentage($usersPercentage),
                    ],
                    'total_questions' => [
                        'count' => $totalQuestions,
                        'percentage' => $questionsPercentage,
                        'vs_last_month' => $this->formatPercentage($questionsPercentage),
                    ],
                    'active_exams' => [
                        'count' => $activeExams,
                        'percentage' => $examsPercentage,
                        'vs_last_month' => $this->formatPercentage($examsPercentage),
                    ],
                    'scholarships' => [
                        'count' => $activeScholarships,
                        'percentage' => $scholarshipsPercentage,
                        'vs_last_month' => $this->formatPercentage($scholarshipsPercentage),
                    ],
                    'user_growth' => $userGrowth,
                    'exam_completion_rate' => $examCompletionRate,
                    'average_score' => round($averageScore, 2),
                    'premium_conversion_rate' => $premiumConversionRate,
                ],
            ]);
        } catch (\Exception $e) {
            // CRITICAL: Log error but return 200 OK with safe fallback
            // NEVER return 500 in production analytics
            Log::error('AdminController::getDashboardStats - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Dashboard statistics retrieved with fallback values',
                'warning' => 'Some statistics could not be calculated',
                'data' => [
                    'total_users' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                    'total_questions' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                    'active_exams' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                    'scholarships' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                    'user_growth' => [],
                    'exam_completion_rate' => 0,
                    'average_score' => 0,
                    'premium_conversion_rate' => 0,
                ]
            ], 200);
        }
    }

    /**
     * Get detailed exam analytics including temporal breakdowns and category stats.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDetailedAnalytics()
    {
        // PRODUCTION SAFETY: Wrap entire analytics logic in global try-catch
        // Always return 200 OK with safe fallback data - NEVER return 500 in production
        try {
            $now = Carbon::now();
            
            // Safe fallback data structure - returned if anything fails
            $safeFallback = [
                'total_users' => 0,
                'total_revenue' => 0,
                'lifetime_revenue' => 0,
                'revenue_by_month' => [],
                'total_exams' => 0,
                'active_subscriptions' => 0,
                'exam_distribution' => [],
                'user_growth' => [],
                'attempts' => [
                    'daily' => 0,
                    'weekly' => 0,
                    'monthly' => 0,
                    'lifetime' => 0,
                ],
                'categories' => []
            ];
            
            // Check required tables exist before querying (with its own safety wrapper)
            try {
                if (!$this->checkRequiredTables()) {
                    Log::warning('AdminController::getDetailedAnalytics - Required tables missing, returning fallback data');
                    return response()->json([
                        'success' => true,
                        'data' => $safeFallback,
                        'message' => 'Analytics data retrieved with fallback values (tables missing)',
                        'warning' => 'Some database tables are not available'
                    ], 200);
                }
            } catch (\Exception $tableError) {
                Log::error('AdminController::getDetailedAnalytics - Table check failed: ' . $tableError->getMessage());
                return response()->json([
                    'success' => true,
                    'data' => $safeFallback,
                    'message' => 'Analytics data retrieved with fallback values',
                    'warning' => 'Database check failed'
                ], 200);
            }
            
            // 1. Temporal Exam Attempt Analytics (with individual safety)
            $stats = $safeFallback;
            
            try {
                $stats['attempts'] = [
                    'daily' => $this->safeCount(ExamAttempt::whereDate('created_at', $now->toDateString())),
                    'weekly' => $this->safeCount(ExamAttempt::whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()])),
                    'monthly' => $this->safeCount(ExamAttempt::whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])),
                    'lifetime' => $this->safeCount(ExamAttempt::query()),
                ];
            } catch (\Exception $attemptError) {
                Log::warning('AdminController::getDetailedAnalytics - Attempt counts failed: ' . $attemptError->getMessage());
                // Keep fallback values for attempts
            }

            // 2. Category-based Analytics (batch queries to avoid N+1)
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
            } catch (\Exception $categoriesError) {
                Log::warning('AdminController::getDetailedAnalytics - Categories fetch failed: ' . $categoriesError->getMessage());
            }
            
            // Add computed totals for convenience
            try {
                $stats['total_exams'] = array_sum(array_column($stats['categories'], 'exam_count'));
                $stats['total_questions'] = array_sum(array_column($stats['categories'], 'question_count'));
                $stats['total_attempts'] = array_sum(array_column($stats['categories'], 'total_attempts'));
            } catch (\Exception $computeError) {
                Log::warning('AdminController::getDetailedAnalytics - Computed totals failed: ' . $computeError->getMessage());
            }

            return response()->json([
                'success' => true,
                'data' => $stats,
                'message' => 'Analytics data retrieved successfully'
            ], 200);
            
        } catch (\Exception $e) {
            // CRITICAL: Log the error but return 200 OK with safe fallback
            // NEVER return 500 in production analytics
            Log::error('AdminController::getDetailedAnalytics - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total_users' => 0,
                    'total_revenue' => 0,
                    'lifetime_revenue' => 0,
                    'revenue_by_month' => [],
                    'total_exams' => 0,
                    'active_subscriptions' => 0,
                    'exam_distribution' => [],
                    'user_growth' => [],
                    'attempts' => [
                        'daily' => 0,
                        'weekly' => 0,
                        'monthly' => 0,
                        'lifetime' => 0,
                    ],
                    'categories' => []
                ],
                'message' => 'Analytics data retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }



    /**
     * Check if required database tables exist.
     *
     * @return bool
     */
    private function checkRequiredTables()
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

    /**
     * Safely execute a count query.
     *
     * @param mixed $query
     * @return int
     */
    private function safeCount($query)
    {
        try {
            return $query->count();
        } catch (\Exception $e) {
            Log::warning('Count query failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Safely check if a table or column exists in the database.
     * Wraps Schema calls in try-catch to prevent exceptions.
     *
     * @param string $table
     * @param string|null $column
     * @return bool
     */
    private function safeSchemaCheck(string $table, ?string $column = null): bool
    {
        try {
            if (!Schema::hasTable($table)) {
                return false;
            }
            
            if ($column !== null && !Schema::hasColumn($table, $column)) {
                return false;
            }
            
            return true;
        } catch (\Exception $e) {
            Log::warning("AdminController::safeSchemaCheck - Failed for table: {$table}, column: {$column}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get aggregate career analytics with comprehensive safety.
     * PRODUCTION SAFETY: Always returns 200 OK with safe fallback data.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCareerAnalytics()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'total_cvs' => 0,
                'total_preferences' => 0,
                'cv_activity_trends' => [],
                'top_career_categories' => [],
                'summary' => [
                    'active_profiles' => 0,
                    'market_interest' => 0,
                    'completion_rate' => 0
                ]
            ]
        ], 200);
    }

    /**
     * Calculate percentage change between last month and current month.
     *
     * @param  int  $lastMonthCount
     * @param  int  $currentMonthCount
     * @return float|int
     */
    private function calculatePercentageChange($lastMonthCount, $currentMonthCount)
    {
        if ($lastMonthCount == 0) {
            return $currentMonthCount > 0 ? 100 : 0;
        }

        return round((($currentMonthCount - $lastMonthCount) / $lastMonthCount) * 100, 2);
    }

    /**
     * Format percentage for display.
     *
     * @param  float|int  $percentage
     * @return string
     */
    private function formatPercentage($percentage)
    {
        $sign = $percentage >= 0 ? '+' : '';

        return $sign.number_format($percentage, 2).'%';
    }

    /**
     * Get recent activity logs for the dashboard with comprehensive safety.
     * PRODUCTION SAFETY: Always returns 200 OK with safe fallback data.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getRecentActivity()
    {
        try {
            // Check if table exists with safety wrapper
            try {
                if (!$this->safeSchemaCheck('student_activity_logs')) {
                    return response()->json([
                        'success' => true,
                        'data' => [],
                        'message' => 'No activity logs available'
                    ], 200);
                }
            } catch (\Exception $schemaError) {
                Log::warning('AdminController::getRecentActivity - Schema check failed: ' . $schemaError->getMessage());
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'message' => 'Activity logs temporarily unavailable'
                ], 200);
            }

            $logs = [];
            try {
                $logs = UserActivityLog::with('user')
                    ->latest()
                    ->paginate(10);
            } catch (\Exception $logsError) {
                Log::warning('AdminController::getRecentActivity - Logs fetch failed: ' . $logsError->getMessage());
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'message' => 'Recent activity retrieved with fallback values'
                ], 200);
            }

            $formattedLogs = [];
            try {
                $formattedLogs = $logs->map(function ($log) {
                    return [
                        'id' => $log->id ?? 0,
                        'user_name' => $log->user?->name ?? 'System',
                        'description' => $log->activity_description ?? $log->description ?? '',
                        'activity_type' => $log->activity_type ?? 'unknown',
                        'created_at' => $log->created_at?->toISOString() ?? now()->toISOString(),
                        'status' => 'success',
                    ];
                })->toArray();
            } catch (\Exception $formatError) {
                Log::warning('AdminController::getRecentActivity - Log formatting failed: ' . $formatError->getMessage());
                $formattedLogs = [];
            }

            return response()->json([
                'success' => true,
                'data' => $logs->items(),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'total_pages' => $logs->lastPage(),
                ],
                'message' => 'Recent activity retrieved successfully'
            ], 200);
            
        } catch (\Exception $e) {
            // CRITICAL: Log error but return 200 OK with safe fallback
            // NEVER return 500 in production analytics
            Log::error('AdminController::getRecentActivity - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => true,
                'data' => [],
                'message' => 'Recent activity retrieved with fallback values',
                'warning' => 'Activity logs could not be loaded'
            ], 200);
        }
    }

    /**
     * Get premium users for admin dashboard.
     * Only shows users with PAID subscriptions (plan price > 0).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPremiumUsers(Request $request)
    {
        try {
            // Validate pagination parameters
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 10);
            
            // Ensure valid pagination values
            $page = max(1, $page);
            $limit = min(max(1, $limit), 100); // Max 100 per page
            
            // Get ALL active premium users (Paid + Giveaway)
            $query = User::where('is_premium', true)
                ->where(function ($q) {
                    $q->where('premium_expires_at', '>', now())
                        ->orWhereNull('premium_expires_at');
                })->orderBy('created_at', 'desc');

            $paginator = $query->paginate($limit);
            $users = $paginator->getCollection();

            // Format users with subscription and payment info
            $formattedUsers = $users->map(function ($user) {
                // Get latest active subscription (could be paid or free)
                $latestSubscription = $user->subscriptions()
                    ->with('plan')
                    ->where('status', 'active')
                    ->latest('start_date')
                    ->first();
                
                $plan = $latestSubscription?->plan;
                
                // Determine source for display
                $source = 'Premium';
                $amountPaid = 0;
                
                if ($latestSubscription) {
                    if ($latestSubscription->source === 'giveaway') {
                        $source = 'Giveaway';
                    } elseif ($latestSubscription->source === 'admin') {
                        $source = 'Admin Grant';
                    } elseif ($latestSubscription->source === 'payment' || ($plan && $plan->price > 0)) {
                        $source = 'Paid Subscription';
                        $amountPaid = (float) ($plan?->price ?? 0);
                    }
                }
                
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'is_premium' => $user->is_premium,
                    'premium_expires_at' => $user->premium_expires_at?->toISOString(),
                    'plan_name' => $plan?->name ?? $source,
                    'source' => $source,
                    'plan_id' => $plan?->id,
                    'amount_paid' => $amountPaid,
                    'currency' => 'ETB',
                    'payment_status' => $latestSubscription?->status ?? 'active',
                    'last_payment_date' => $latestSubscription?->start_date?->toISOString(),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedUsers,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'total_pages' => $paginator->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getPremiumUsers error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load premium users',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
                'data' => [],
            ], 500);
        }
    }

    /**
     * Calculate billing cycle text from duration days.
     *
     * @param int|null $durationDays
     * @return string
     */
    private function calculateBillingCycle(?int $durationDays): string
    {
        if (!$durationDays) {
            return 'N/A';
        }
        
        if ($durationDays <= 7) {
            return 'Weekly';
        } elseif ($durationDays <= 31) {
            return 'Monthly';
        } elseif ($durationDays <= 95) {
            return 'Quarterly';
        } elseif ($durationDays <= 366) {
            return 'Yearly';
        } else {
            return $durationDays . ' Days';
        }
    }

    /**
     * Get all users for admin dashboard.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAllUsers(Request $request)
    {
        try {
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 15);
            $search = $request->get('search', '');
            $role = $request->get('role', '');
            
            $page = max(1, $page);
            $limit = min(max(1, $limit), 100);

            $query = User::query()->with(['role', 'dept', 'university', 'telegramAccount']);

            // Search by name or email
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                      ->orWhere('email', 'like', '%' . $search . '%');
                });
            }

            // Filter by role — use role_id FK
            if ($role && in_array($role, ['admin', 'encoder', 'student', 'teacher', 'promoter'])) {
                $roleModel = \App\Models\Role::where('slug', $role)->first();
                if ($roleModel) {
                    $query->where('role_id', $roleModel->id);
                }
            }

            $paginator = $query->orderBy('created_at', 'desc')->paginate($limit);
            $users = $paginator->getCollection();

            // Calculate counts for tabs — single grouped query
            try {
                $allCount = User::count();
                $roleCounts = DB::table('users')
                    ->join('roles', 'users.role_id', '=', 'roles.id')
                    ->whereIn('roles.slug', ['student', 'admin', 'encoder', 'teacher', 'promoter'])
                    ->select('roles.slug', DB::raw('COUNT(*) as count'))
                    ->groupBy('roles.slug')
                    ->pluck('count', 'slug');

                $counts = [
                    'all' => $allCount,
                    'student' => (int) $roleCounts->get('student', 0),
                    'admin' => (int) $roleCounts->get('admin', 0),
                    'encoder' => (int) $roleCounts->get('encoder', 0),
                    'teacher' => (int) $roleCounts->get('teacher', 0),
                    'promoter' => (int) $roleCounts->get('promoter', 0),
                ];
            } catch (\Exception $e) {
                Log::warning('AdminController::getAllUsers - Role count failed: ' . $e->getMessage());
                $counts = [
                    'all' => 0,
                    'student' => 0,
                    'admin' => 0,
                    'encoder' => 0,
                    'teacher' => 0,
                    'promoter' => 0,
                ];
            }

            // Format for admin dashboard
            $formattedUsers = $users->map(function ($user) {
                $role = $user->getRelationValue('role');
                $dept = $user->getRelationValue('dept');
                $university = $user->getRelationValue('university');
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone_number,
                    'role' => $role?->name ?? $role?->slug ?? 'Student',
                    'role_slug' => $role?->slug ?? 'student',
                    'is_active' => $user->is_active,
                    'is_premium' => $user->is_premium,
                    'email_verified' => $user->hasVerifiedEmail(),
                    'telegram_linked' => $user->hasLinkedTelegram(),
                    'joined' => $user->created_at?->format('Y-m-d'),
                    'created_at' => $user->created_at,
                    'dept_id' => $user->dept_id,
                    'department' => $dept?->name,
                    'university_id' => $user->university_id,
                    'university' => $university?->name ?? $university?->name_en ?? $user->university,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedUsers,
                'counts' => $counts,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'total_pages' => $paginator->lastPage(),
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getAllUsers error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to load users',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
                'data' => [],
                'pagination' => [
                    'current_page' => 1,
                    'per_page' => 15,
                    'total' => 0,
                    'total_pages' => 0,
                ]
            ], 500);
        }
    }
}
