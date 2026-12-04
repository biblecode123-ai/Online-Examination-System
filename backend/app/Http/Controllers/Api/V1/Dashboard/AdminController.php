<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Api\V1\BaseController;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AdminController extends BaseController
{
    public function dashboard(): JsonResponse
    {
        // Cache dashboard for 2 minutes to prevent NPROC exhaustion from repeated heavy queries
        $cacheKey = 'ofijan:admin:dashboard:' . date('Y-m-d-H-i'); // Rotates every minute
        $cacheKey = 'ofijan:admin:dashboard'; // 2-min TTL instead

        $data = Cache::remember($cacheKey, 120, function () {
            return $this->buildDashboardData();
        });

        return $this->successResponse($data);
    }

    private function buildDashboardData(): array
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
            'total_promoters' => 0,
            'total_revenue' => 0,
            'lifetime_revenue' => 0,
            'active_subscriptions' => 0,
            'recent_activity' => [],
            'exams_by_category' => [],
            'monthly_submissions' => [],
            'user_growth' => [],
            'revenue_by_month' => [],
            'exam_attempts_by_month' => [],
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
            $lifetimeRevenue = 0;
            $activeSubscriptions = 0;
            $recentActivity = [];
            $examsByCategory = [];
            $monthlySubmissions = [];
            $userGrowth = [];
            $revenueByMonth = [];
            $examAttemptsByMonth = [];

            try {
                $totalUsers = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
                })->count();
                $totalStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
                $totalAdmins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
                $totalEncoders = User::whereHas('role', function ($q) { $q->where('slug', 'encoder'); })->count();
                $totalTeachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
                $totalPromoters = User::whereHas('role', function ($q) { $q->where('slug', 'promoter'); })->count();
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
                $activeExams = $totalExams;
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

            try {
                if ($this->safeSchemaCheck('subscription_payments')) {
                    $totalRevenue = SubscriptionPayment::where('status', 'approved')
                        ->sum('amount') ?? 0;
                    $lifetimeRevenue = $totalRevenue;
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Revenue calculation failed: ' . $e->getMessage());
            }

            try {
                if ($this->safeSchemaCheck('subscriptions')) {
                    $activeSubscriptions = Subscription::where('status', 'active')
                        ->where('end_date', '>', now())
                        ->count();
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Active subscriptions count failed: ' . $e->getMessage());
            }

            // Exams by Category
            try {
                $examsByCategory = Exam::select('exam_categories.name as category_name', DB::raw('count(exams.id) as count'))
                    ->leftJoin('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
                    ->whereNull('exams.deleted_at')
                    ->groupBy('exam_categories.id', 'exam_categories.name')
                    ->orderByDesc('count')
                    ->get()
                    ->map(function ($item) {
                        return [
                            'category' => $item->category_name ?? 'Uncategorized',
                            'count' => $item->count ?? 0,
                        ];
                    })->toArray();
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Exams by category failed: ' . $e->getMessage());
            }

            // Monthly Submissions — single grouped query instead of 12 individual
            try {
                $now = Carbon::now();
                $rawMonthly = Question::select(
                    DB::raw('YEAR(created_at) as yr'),
                    DB::raw('MONTH(created_at) as mo'),
                    DB::raw('COUNT(*) as cnt')
                )
                    ->where('created_at', '>=', $now->copy()->subMonths(11)->startOfMonth())
                    ->groupBy('yr', 'mo')
                    ->orderBy('yr')
                    ->orderBy('mo')
                    ->get()
                    ->keyBy(fn ($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

                for ($i = 11; $i >= 0; $i--) {
                    $date = $now->copy()->subMonths($i);
                    $key = $date->format('Y-m');
                    $row = $rawMonthly->get($key);
                    $monthlySubmissions[] = [
                        'month' => $date->format('M'),
                        'year' => $date->format('Y'),
                        'count' => $row ? (int) $row->cnt : 0,
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Monthly submissions failed: ' . $e->getMessage());
            }

            // User Growth — single grouped query instead of 6 individual
            try {
                $now = Carbon::now();
                $rawGrowth = User::select(
                    DB::raw('YEAR(created_at) as yr'),
                    DB::raw('MONTH(created_at) as mo'),
                    DB::raw('COUNT(*) as cnt')
                )
                    ->whereHas('role', fn ($q) => $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']))
                    ->where('created_at', '>=', $now->copy()->subMonths(5)->startOfMonth())
                    ->groupBy('yr', 'mo')
                    ->orderBy('yr')
                    ->orderBy('mo')
                    ->get()
                    ->keyBy(fn ($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

                for ($i = 5; $i >= 0; $i--) {
                    $date = $now->copy()->subMonths($i);
                    $key = $date->format('Y-m');
                    $row = $rawGrowth->get($key);
                    $userGrowth[] = [
                        'month' => $date->format('M'),
                        'year' => $date->format('Y'),
                        'count' => $row ? (int) $row->cnt : 0,
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - User growth failed: ' . $e->getMessage());
            }

            // Revenue by Month — single grouped query instead of 12 individual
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

            // Exam Attempts by Month — single grouped query instead of 12 individual
            try {
                $now = Carbon::now();
                $rawAttempts = ExamAttempt::select(
                    DB::raw('YEAR(created_at) as yr'),
                    DB::raw('MONTH(created_at) as mo'),
                    DB::raw('COUNT(*) as cnt')
                )
                    ->where('created_at', '>=', $now->copy()->subMonths(11)->startOfMonth())
                    ->groupBy('yr', 'mo')
                    ->orderBy('yr')
                    ->orderBy('mo')
                    ->get()
                    ->keyBy(fn ($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

                for ($i = 11; $i >= 0; $i--) {
                    $date = $now->copy()->subMonths($i);
                    $key = $date->format('Y-m');
                    $row = $rawAttempts->get($key);
                    $examAttemptsByMonth[] = [
                        'month' => $date->format('M'),
                        'year' => $date->format('Y'),
                        'count' => $row ? (int) $row->cnt : 0,
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('AdminController::dashboard - Exam attempts by month failed: ' . $e->getMessage());
            }

            return [
                'total_users' => $totalUsers,
                'total_students' => $totalStudents ?? 0,
                'total_admins' => $totalAdmins ?? 0,
                'total_encoders' => $totalEncoders ?? 0,
                'total_teachers' => $totalTeachers ?? 0,
                'total_promoters' => $totalPromoters ?? 0,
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
                'active_subscriptions' => $activeSubscriptions,
                'recent_activity' => $recentActivity,
                'exams_by_category' => $examsByCategory,
                'monthly_submissions' => $monthlySubmissions,
                'user_growth' => $userGrowth,
                'revenue_by_month' => $revenueByMonth,
                'exam_attempts_by_month' => $examAttemptsByMonth,
            ];

        } catch (\Exception $e) {
            Log::error('AdminController::dashboard - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return $safeFallback;
        }
    }

    public function getUserStats(Request $request): JsonResponse
    {
        try {
            $total = User::count();
            $students = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
            $teachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
            $admins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
            $encoders = User::whereHas('role', function ($q) { $q->where('slug', 'encoder'); })->count();
            $promoters = User::whereHas('role', function ($q) { $q->where('slug', 'promoter'); })->count();
            $premium = User::where('is_premium', true)->count();

            return $this->successResponse([
                'total' => $total,
                'byRole' => [
                    'student' => $students,
                    'teacher' => $teachers,
                    'admin' => $admins,
                    'encoder' => $encoders,
                    'promoter' => $promoters,
                ],
                'premium' => $premium,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getUserStats error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to fetch user statistics', $e);
        }
    }

    public function getDashboardStats(): JsonResponse
    {
        try {
            $now = Carbon::now();
            $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
            $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();

            $totalUsers = User::whereHas('role', function ($q) {
                $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
            })->count();
            $usersLastMonth = User::whereHas('role', function ($q) {
                    $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']);
                })
                ->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])
                ->count();
            $usersPercentage = $this->calculatePercentageChange($usersLastMonth, $totalUsers - $usersLastMonth);

            $totalQuestions = Question::count();
            $questionsLastMonth = Question::whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
            $questionsPercentage = $this->calculatePercentageChange($questionsLastMonth, $totalQuestions - $questionsLastMonth);

            $activeExams = Exam::where('is_active', true)->count();
            $examsLastMonth = Exam::whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
            $examsPercentage = $this->calculatePercentageChange($examsLastMonth, $activeExams - $examsLastMonth);

            $userGrowth = [];
            $rawGrowth = User::select(
                DB::raw('YEAR(created_at) as yr'),
                DB::raw('MONTH(created_at) as mo'),
                DB::raw('COUNT(*) as cnt')
            )
                ->whereHas('role', fn ($q) => $q->whereIn('slug', ['student', 'admin', 'encoder', 'teacher', 'promoter']))
                ->where('created_at', '>=', $now->copy()->subMonths(5)->startOfMonth())
                ->groupBy('yr', 'mo')
                ->orderBy('yr')
                ->orderBy('mo')
                ->get()
                ->keyBy(fn ($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

            for ($i = 5; $i >= 0; $i--) {
                $date = $now->copy()->subMonths($i);
                $key = $date->format('Y-m');
                $row = $rawGrowth->get($key);
                $userGrowth[] = [
                    'date' => $date->format('Y-m'),
                    'count' => $row ? (int) $row->cnt : 0,
                ];
            }

            $totalAttempts = ExamAttempt::count();
            $completedAttempts = ExamAttempt::where('status', 'completed')->count();
            $examCompletionRate = $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 2) : 0;

            $averageScore = ExamAttempt::where('status', 'completed')
                ->whereNotNull('score')
                ->avg('score') ?? 0;

            $totalStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
            $premiumStudents = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })
                ->where('is_premium', true)
                ->count();
            $premiumConversionRate = $totalStudents > 0 ? round(($premiumStudents / $totalStudents) * 100, 2) : 0;

            return $this->successResponse([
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
                'user_growth' => $userGrowth,
                'exam_completion_rate' => $examCompletionRate,
                'average_score' => round($averageScore, 2),
                'premium_conversion_rate' => $premiumConversionRate,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getDashboardStats - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return $this->successResponse([
                'total_users' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'total_questions' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'active_exams' => ['count' => 0, 'percentage' => 0, 'vs_last_month' => '0%'],
                'user_growth' => [],
                'exam_completion_rate' => 0,
                'average_score' => 0,
                'premium_conversion_rate' => 0,
            ], 'Dashboard statistics retrieved with fallback values');
        }
    }

    public function getDetailedAnalytics(): JsonResponse
    {
        try {
            $now = Carbon::now();

            $safeFallback = [
                'total_users' => 0,
                'total_revenue' => 0,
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

            try {
                if (!$this->checkRequiredTables()) {
                    return $this->successResponse($safeFallback, 'Analytics data retrieved with fallback values (tables missing)');
                }
            } catch (\Exception $tableError) {
                return $this->successResponse($safeFallback, 'Analytics data retrieved with fallback values');
            }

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
            } catch (\Exception $categoriesError) {
                Log::warning('AdminController::getDetailedAnalytics - Categories fetch failed: ' . $categoriesError->getMessage());
            }

            try {
                $stats['total_exams'] = array_sum(array_column($stats['categories'], 'exam_count'));
                $stats['total_questions'] = array_sum(array_column($stats['categories'], 'question_count'));
                $stats['total_attempts'] = array_sum(array_column($stats['categories'], 'total_attempts'));
            } catch (\Exception $computeError) {
                Log::warning('AdminController::getDetailedAnalytics - Computed totals failed: ' . $computeError->getMessage());
            }

            return $this->successResponse($stats, 'Analytics data retrieved successfully');

        } catch (\Exception $e) {
            Log::error('AdminController::getDetailedAnalytics - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return $this->successResponse([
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
            ], 'Analytics data retrieved with fallback values');
        }
    }

    public function getPremiumUsers(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 10);

            $page = max(1, $page);
            $limit = min(max(1, $limit), 100);

            $query = User::where('is_premium', true)
                ->where(function ($q) {
                    $q->where('premium_expires_at', '>', now())
                        ->orWhereNull('premium_expires_at');
                })->orderBy('created_at', 'desc');

            $paginator = $query->paginate($limit);
            $users = $paginator->getCollection();

            $formattedUsers = $users->map(function ($user) {
                $latestSubscription = $user->subscriptions()
                    ->with('plan')
                    ->where('status', 'active')
                    ->latest('start_date')
                    ->first();

                $plan = $latestSubscription?->plan;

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

            return $this->successResponse([
                'data' => $formattedUsers,
            ], 'Success', 200, [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'total_pages' => $paginator->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getPremiumUsers error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to load premium users', $e);
        }
    }

    public function getAllUsers(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 15);
            $search = $request->get('search', '');
            $role = $request->get('role', '');

            $page = max(1, $page);
            $limit = min(max(1, $limit), 100);

            $query = User::query()->with(['role', 'dept', 'university']);

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                      ->orWhere('email', 'like', '%' . $search . '%');
                });
            }

            if ($role && in_array($role, ['admin', 'encoder', 'student', 'teacher', 'promoter'])) {
                $roleModel = \App\Models\Role::where('slug', $role)->first();
                if ($roleModel) {
                    $query->where('role_id', $roleModel->id);
                }
            }

            $paginator = $query->orderBy('created_at', 'desc')->paginate($limit);
            $users = $paginator->getCollection();

            // Single grouped query for role counts
            try {
                $allCount = User::count();
                $roleCounts = \Illuminate\Support\Facades\DB::table('users')
                    ->join('roles', 'users.role_id', '=', 'roles.id')
                    ->whereIn('roles.slug', ['student', 'admin', 'encoder', 'teacher', 'promoter'])
                    ->select('roles.slug', \Illuminate\Support\Facades\DB::raw('COUNT(*) as count'))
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
                \Illuminate\Support\Facades\Log::warning('AdminController::getAllUsers - Role count failed: ' . $e->getMessage());
                $counts = [
                    'all' => 0,
                    'student' => 0,
                    'admin' => 0,
                    'encoder' => 0,
                    'teacher' => 0,
                ];
            }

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
                    'joined' => $user->created_at?->format('Y-m-d'),
                    'created_at' => $user->created_at,
                    'dept_id' => $user->dept_id,
                    'department' => $dept?->name,
                    'university_id' => $user->university_id,
                    'university' => $university?->name ?? $university?->name_en ?? $user->university,
                ];
            });

            return $this->successResponse([
                'data' => $formattedUsers,
                'counts' => $counts,
            ], 'Success', 200, [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'total_pages' => $paginator->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getAllUsers error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to load users', $e);
        }
    }

    public function userStatistics(): JsonResponse
    {
        try {
            $total = User::count();
            $students = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
            $teachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
            $admins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
            $encoders = User::whereHas('role', function ($q) { $q->where('slug', 'encoder'); })->count();
            $promoters = User::whereHas('role', function ($q) { $q->where('slug', 'promoter'); })->count();
            $premium = User::where('is_premium', true)->count();

            return $this->successResponse([
                'total' => $total,
                'byRole' => [
                    'student' => $students,
                    'teacher' => $teachers,
                    'admin' => $admins,
                    'encoder' => $encoders,
                    'promoter' => $promoters,
                ],
                'premium' => $premium,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::userStatistics error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to fetch user statistics', $e);
        }
    }

    public function getSystemSettings(): JsonResponse
    {
        $settings = SystemSetting::all()->pluck('setting_value', 'setting_key');

        return $this->successResponse($settings);
    }

    public function updateSystemSetting(Request $request): JsonResponse
    {
        $settings = $request->all();

        foreach ($settings as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value);
            }
            SystemSetting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        return $this->successResponse(null, 'Settings updated successfully');
    }

    public function getExamStats(): JsonResponse
    {
        try {
            $totalExams = Exam::count();
            $activeExams = Exam::where('is_active', true)->count();

            $examsByCategory = Exam::join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
                ->select('exam_categories.name as name', DB::raw('count(exams.id) as exam_count'))
                ->whereNull('exams.deleted_at')
                ->groupBy('exam_categories.id', 'exam_categories.name')
                ->get();

            $totalAttempts = ExamAttempt::count();
            $completedAttempts = ExamAttempt::where('status', 'completed')->count();

            return $this->successResponse([
                'total_exams' => $totalExams,
                'active_exams' => $activeExams,
                'exams_by_category' => $examsByCategory,
                'total_attempts' => $totalAttempts,
                'completed_attempts' => $completedAttempts,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getExamStats error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to fetch exam statistics', $e);
        }
    }

    public function getSubscriptionStats(): JsonResponse
    {
        try {
            $totalSubscriptions = Subscription::count();
            $activeSubscriptions = Subscription::where('status', 'active')
                ->where('end_date', '>', now())
                ->count();
            $totalRevenue = SubscriptionPayment::where('status', 'approved')->sum('amount') ?? 0;
            $pendingPayments = SubscriptionPayment::where('status', 'pending')->count();

            return $this->successResponse([
                'total_subscriptions' => $totalSubscriptions,
                'active_subscriptions' => $activeSubscriptions,
                'total_revenue' => round($totalRevenue, 2),
                'pending_payments' => $pendingPayments,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminController::getSubscriptionStats error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to fetch subscription statistics', $e);
        }
    }

    public function manageSubscription(Request $request): JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'action' => 'required|in:activate,deactivate,extend',
            'days' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        try {
            $user = User::findOrFail($request->user_id);

            switch ($request->action) {
                case 'activate':
                    $user->is_premium = true;
                    $user->premium_expires_at = $request->days
                        ? now()->addDays($request->days)
                        : now()->addDays(30);
                    $user->save();
                    return $this->successResponse(null, 'Subscription activated successfully');

                case 'deactivate':
                    $user->is_premium = false;
                    $user->premium_expires_at = null;
                    $user->save();
                    return $this->successResponse(null, 'Subscription deactivated successfully');

                case 'extend':
                    if (!$request->days) {
                        return $this->errorResponse('Days parameter required for extend action', 422);
                    }
                    $currentExpiry = $user->premium_expires_at && $user->premium_expires_at->isFuture()
                        ? $user->premium_expires_at
                        : now();
                    $user->premium_expires_at = $currentExpiry->addDays($request->days);
                    $user->is_premium = true;
                    $user->save();
                    return $this->successResponse(null, 'Subscription extended successfully');
            }
        } catch (\Exception $e) {
            Log::error('AdminController::manageSubscription error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to manage subscription', $e);
        }
    }

    private function checkRequiredTables(): bool
    {
        try {
            $requiredTables = ['exams', 'exam_attempts', 'exam_categories', 'questions'];

            foreach ($requiredTables as $table) {
                if (!Schema::hasTable($table)) {
                    return false;
                }
            }

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function safeCount($query): int
    {
        try {
            return $query->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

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
