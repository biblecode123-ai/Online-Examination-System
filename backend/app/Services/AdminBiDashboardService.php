<?php

namespace App\Services;

use App\Models\ApprovedPayment;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Plan;
use App\Models\Question;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\University;
use App\Models\UserActivityLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AdminBiDashboardService
{
    /**
     * Cache dashboard analytics for 5 minutes to reduce DB load.
     */
    private const CACHE_TTL = 300;

    /**
     * Try-cache or compute directly.
     *
     * On serverless deployments (Laravel Vapor / AWS Lambda), the file-based
     * cache driver may fail because the filesystem is read-only. This wrapper
     * catches cache errors and falls back to computing the data directly.
     */
    private function cacheOrCompute(string $key, int $ttl, callable $callback): mixed
    {
        // Try cache read first (may throw on Lambda read-only filesystem)
        try {
            $cached = Cache::get($key);
            if ($cached !== null) {
                return $cached;
            }
        } catch (\Exception $e) {
            // Cache unavailable — will compute below
        }

        // Compute the value (always happens exactly once)
        $value = $callback();

        // Best-effort cache write — failures (e.g. Lambda) are silently caught
        try {
            Cache::put($key, $value, $ttl);
        } catch (\Exception $e) {
            Log::warning("BI cache store failed for '{$key}': " . $e->getMessage());
        }

        return $value;
    }

    /**
     * Check if the approved_payments table exists (migration may not be run yet).
     * The result is cached in memory for the duration of the request.
     */
    private function hasApprovedPaymentsTable(): bool
    {
        static $exists = null;
        if ($exists === null) {
            $exists = Schema::hasTable('approved_payments');
        }
        return $exists;
    }

    /**
     * Get the approved payment amount sum, with fallback to the old
     * subscription_payments table if the migration hasn't been run yet.
     */
    private function getApprovedRevenue(string $column = 'amount'): float
    {
        if ($this->hasApprovedPaymentsTable()) {
            $sum = (float) ApprovedPayment::sum($column);
            Log::info("BI Revenue Debug: ApprovedPayments sum: " . $sum);
            return $sum;
        }
        $sum = (float) SubscriptionPayment::where('status', 'approved')->sum($column);
        Log::info("BI Revenue Debug: SubscriptionPayment fallback sum: " . $sum);
        return $sum;
    }

    /**
     * Get the approved payment amount sum filtered by date range, with fallback.
     */
    private function getApprovedRevenueBetween(\Carbon\Carbon $start, \Carbon\Carbon $end): float
    {
        if ($this->hasApprovedPaymentsTable()) {
            return (float) ApprovedPayment::whereBetween('approved_at', [$start, $end])
                ->sum('amount');
        }
        return (float) SubscriptionPayment::where('status', 'approved')
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');
    }

    /**
     * Get distinct paying subscriber count from approved_payments, with fallback.
     */
    private function getPayingSubscribersCount(): int
    {
        if ($this->hasApprovedPaymentsTable()) {
            $count = (int) ApprovedPayment::distinct('user_id')->count('user_id');
            Log::info("BI Revenue Debug: ApprovedPayments count: " . $count);
            return $count;
        }
        $count = (int) User::where('is_premium', true)
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('subscription_payments')
                    ->whereColumn('subscription_payments.user_id', 'users.id')
                    ->where('subscription_payments.status', 'approved');
            })->count();
        Log::info("BI Revenue Debug: SubscriptionPayment fallback count: " . $count);
        return $count;
    }

    /**
     * Get revenue by plan breakdown from approved_payments, with fallback.
     */
    private function getRevenueByPlan(): array
    {
        if ($this->hasApprovedPaymentsTable()) {
            return ApprovedPayment::select('plan_name', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
                ->groupBy('plan_name')
                ->orderByDesc('total')
                ->get()
                ->map(fn($row) => [
                    'plan_name' => $row->plan_name ?? 'Unknown',
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ])
                ->toArray();
        }
        return Subscription::where('status', 'active')
            ->where('end_date', '>', now())
            ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
            ->select('plans.name', DB::raw('COUNT(*) as count'), DB::raw('SUM(plans.price) as total'))
            ->groupBy('plans.id', 'plans.name')
            ->get()
            ->map(fn($row) => [
                'plan_name' => $row->name,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ])
            ->toArray();
    }

    /**
     * Helper to query users by role(s) safely.
     * Note: users.role string column was dropped in migration fix_user_roles_relationship.
     * We now query via role_id FK -> roles table only.
     */
    private function userRoleQuery(array $roles)
    {
        return User::whereExists(function ($sub) use ($roles) {
            $sub->select(DB::raw(1))
                ->from('roles')
                ->whereColumn('roles.id', 'users.role_id')
                ->whereIn('roles.slug', $roles);
        });
    }

    private function studentQuery()
    {
        return $this->userRoleQuery(['student']);
    }

    // ────────────────────────────────────────────────────────────
    //  SECTION 1: SYSTEM OVERVIEW
    // ────────────────────────────────────────────────────────────

    public function getSummary(): array
    {
        $cacheKey = 'bi_dashboard_summary';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            $now = Carbon::now();
            $startOfMonth = $now->copy()->startOfMonth();

            $totalUsers = $this->userRoleQuery(['student', 'admin', 'encoder', 'teacher'])->count();

            $totalStudents = $this->studentQuery()->count();

            $totalExams = Exam::count();
            $totalQuestions = Question::count();
            $totalAttempts = ExamAttempt::count();
            $completedAttempts = ExamAttempt::where('status', 'completed')->count();
            $premiumUsers = User::where('is_premium', true)->count();

            // Active subscriptions = status=active AND not expired
            $activeSubscriptions = Subscription::where('status', 'active')->where('end_date', '>', $now)->count();

            // Lifetime revenue = sum of approved_payments.amount
            // Falls back to old subscription_payments table if migration not yet run.
            $totalRevenue = $this->getApprovedRevenue();

            // Pending revenue = sum of pending subscription_payments.amount
            $pendingRevenue = (float) SubscriptionPayment::where('status', 'pending')
                ->sum('amount') ?? 0;

            $totalCategories = ExamCategory::count();
            $activeExams = Exam::where('is_active', true)->count();
            $pendingQuestions = Question::where('approved', false)->count();

            // Monthly new users
            $monthlyNewUsers = $this->studentQuery()->where('created_at', '>=', $startOfMonth)->count();

            // Monthly attempts
            $monthlyAttempts = ExamAttempt::where('created_at', '>=', $startOfMonth)->count();

            return [
                'total_users' => $totalUsers,
                'total_students' => $totalStudents,
                'total_exams' => $totalExams,
                'total_questions' => $totalQuestions,
                'total_attempts' => $totalAttempts,
                'completed_attempts' => $completedAttempts,
                'completion_rate' => $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 1) : 0,
                'premium_users' => $premiumUsers,
                'active_subscriptions' => $activeSubscriptions,
                'total_revenue' => round($totalRevenue, 2),
                'pending_revenue' => round($pendingRevenue, 2),
                'total_categories' => $totalCategories,
                'active_exams' => $activeExams,
                'pending_questions' => $pendingQuestions,
                'monthly_new_users' => $monthlyNewUsers,
                'monthly_attempts' => $monthlyAttempts,
                'premium_conversion_rate' => $totalStudents > 0 ? round(($premiumUsers / $totalStudents) * 100, 1) : 0,
            ];
        });
    }


    // ────────────────────────────────────────────────────────────
    //  SECTION 2: EXAM INTELLIGENCE (Phase 2 — windowed analytics)
    // ────────────────────────────────────────────────────────────

    /**
     * Normalize the optional date window shared by analytics endpoints.
     * Accepts Y-m-d or datetime strings; date_to becomes inclusive end-of-day
     * for bare dates. Invalid values are ignored (fail-open), matching the
     * user directory's existing behavior. Returns [from, to] as Carbon|null.
     */
    private function resolveWindow(?string $dateFrom, ?string $dateTo): array
    {
        $from = null;
        $to = null;
        try {
            if ($dateFrom !== null && $dateFrom !== '') {
                $from = Carbon::hasFormat($dateFrom, 'Y-m-d')
                    ? Carbon::createFromFormat('Y-m-d', $dateFrom)->startOfDay()
                    : Carbon::parse($dateFrom);
            }
            if ($dateTo !== null && $dateTo !== '') {
                $to = Carbon::hasFormat($dateTo, 'Y-m-d')
                    ? Carbon::createFromFormat('Y-m-d', $dateTo)->endOfDay()
                    : Carbon::parse($dateTo);
            }
        } catch (\Exception $e) {
            Log::warning('BI analytics: invalid date window ignored', ['date_from' => $dateFrom, 'date_to' => $dateTo]);
            $from = $from instanceof Carbon ? $from : null;
            $to = null;
        }
        return [$from, $to];
    }

    /**
     * Stable cache-key segment for a window ('all' = unbounded side).
     * Second precision so datetime windows never collide.
     */
    private function windowKeySuffix(?\Carbon\Carbon $from, ?\Carbon\Carbon $to): string
    {
        return 'w' . ($from ? $from->format('YmdHis') : 'all') . '_' . ($to ? $to->format('YmdHis') : 'all');
    }

    /**
     * Canonical per-group attempt metrics shared by the windowed endpoints.
     *
     * Pass/fail uses each exam's CURRENT exams.passing_percentage (COALESCE 50).
     * CAVEAT (documented in the analytics contract): that is today's config,
     * not a submission-time snapshot — the snapshot (C-7) is a separate change.
     *
     * Raw joins intentionally bypass the soft-delete scope: attempts against
     * since-deleted exams remain real history and surface as "Deleted Exam".
     *
     * @param string $keySelectExpr e.g. 'exam_attempts.exam_id as group_key'
     * @param string $keyGroupExpr  e.g. 'exam_attempts.exam_id' (column, no alias)
     */
    private function attemptMetrics(array $window, string $keySelectExpr, string $keyGroupExpr, ?callable $configure = null): array
    {
        [$from, $to] = $window;

        $q = ExamAttempt::query()
            ->join('exams', 'exams.id', '=', 'exam_attempts.exam_id')
            ->selectRaw($keySelectExpr)
            ->selectRaw('COUNT(*) as total_attempts')
            ->selectRaw("SUM(CASE WHEN exam_attempts.status = 'completed' THEN 1 ELSE 0 END) as completed_attempts")
            ->selectRaw('COUNT(DISTINCT exam_attempts.user_id) as unique_students')
            ->selectRaw('SUM(CASE WHEN exam_attempts.score IS NOT NULL AND (CASE WHEN exam_attempts.passed IS NOT NULL THEN exam_attempts.passed ELSE exam_attempts.score >= COALESCE(exam_attempts.pass_mark, exams.passing_percentage, 50) END) THEN 1 ELSE 0 END) as passes')
            ->selectRaw('SUM(CASE WHEN exam_attempts.score IS NOT NULL AND (CASE WHEN exam_attempts.passed IS NOT NULL THEN NOT exam_attempts.passed ELSE exam_attempts.score < COALESCE(exam_attempts.pass_mark, exams.passing_percentage, 50) END) THEN 1 ELSE 0 END) as fails')
            ->selectRaw("AVG(CASE WHEN exam_attempts.status = 'completed' THEN exam_attempts.score END) as average_score")
            ->groupBy(DB::raw($keyGroupExpr));
        if ($configure) {
            $configure($q);
        }


        if ($from) {
            $q->where('exam_attempts.created_at', '>=', $from);
        }
        if ($to) {
            $q->where('exam_attempts.created_at', '<=', $to);
        }

        return $q->get()->map(fn ($r) => [
            'key' => $r->group_key,
            'total_attempts' => (int) $r->total_attempts,
            'completed_attempts' => (int) $r->completed_attempts,
            'unique_students' => (int) $r->unique_students,
            'passes' => (int) $r->passes,
            'fails' => (int) $r->fails,
            'pass_rate' => $r->completed_attempts > 0 ? round(($r->passes / $r->completed_attempts) * 100, 1) : 0.0,
            'average_score' => $r->average_score !== null ? round((float) $r->average_score, 1) : null,
        ])->all();
    }

    /**
     * GET /admin/bi/dashboard/exam-analytics?date_from=&date_to=&limit=
     * Per-exam participation + performance. Optional date window on attempt creation.
     */
    public function getExamAnalytics(?string $dateFrom = null, ?string $dateTo = null, int $limit = 50): array
    {
        [$from, $to] = $this->resolveWindow($dateFrom, $dateTo);
        $cacheKey = 'bi_exam_analytics_' . $this->windowKeySuffix($from, $to) . '_' . $limit;

        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () use ($from, $to, $limit) {
            $rows = $this->attemptMetrics([$from, $to], 'exam_attempts.exam_id as group_key', 'exam_attempts.exam_id');

            $exams = Exam::with('category')
                ->whereIn('id', collect($rows)->pluck('key')->all())
                ->get()
                ->keyBy('id');

            return collect($rows)
                ->map(function ($row) use ($exams) {
                    $exam = $exams->get($row['key']);
                    $row['exam_title'] = $exam?->exam_title ?? 'Deleted Exam';
                    $row['category_name'] = $exam?->category?->name ?? 'Unknown';
                    $row['is_active'] = (bool) ($exam?->is_active ?? false);
                    return $row;
                })
                ->sortByDesc('total_attempts')
                ->take($limit)
                ->values()
                ->all();
        });
    }

    /**
     * GET /admin/bi/dashboard/category-analytics?date_from=&date_to=
     * Per-category participation + performance (drill-down level 1).
     */
    public function getCategoryAnalytics(?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$from, $to] = $this->resolveWindow($dateFrom, $dateTo);
        $cacheKey = 'bi_category_analytics_' . $this->windowKeySuffix($from, $to);

        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () use ($from, $to) {
            $rows = $this->attemptMetrics([$from, $to], 'exams.category_id as group_key', 'exams.category_id');

            $cats = ExamCategory::whereIn('id', collect($rows)->pluck('key')->all())->get()->keyBy('id');

            return collect($rows)
                ->map(function ($row) use ($cats) {
                    $cat = $cats->get($row['key']);
                    $row['category_name'] = $cat?->name ?? 'Unknown';
                    $row['slug'] = $cat?->slug;
                    return $row;
                })
                ->sortByDesc('total_attempts')
                ->values()
                ->all();
        });
    }

    /**
     * GET /admin/bi/dashboard/retakes?date_from=&date_to=
     * Retake distribution per the analytics contract:
     *  - attempts_per_user_exam: user-exam pairs bucketed by attempt count 1 / 2 / 3 / 4+
     *  - first_time_participants: users whose FIRST-EVER attempt is inside the window
     *  - returning_participants: users with >=1 attempt before the window AND >=1 inside
     */
    public function getRetakeAnalytics(?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$from, $to] = $this->resolveWindow($dateFrom, $dateTo);
        $cacheKey = 'bi_retakes_' . $this->windowKeySuffix($from, $to);
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () use ($from, $to) {
            // (user, exam) attempt-count pairs inside the window
            $distQuery = DB::table('exam_attempts')
                ->selectRaw('user_id, exam_id, COUNT(*) as attempts')
                ->groupBy('user_id', 'exam_id');
            if ($from) {
                $distQuery->where('created_at', '>=', $from);
            }
            if ($to) {
                $distQuery->where('created_at', '<=', $to);
            }
            $dist = $distQuery->get();

            $buckets = ['1' => 0, '2' => 0, '3' => 0, '4+' => 0];
            foreach ($dist as $row) {
                $n = (int) $row->attempts;
                $buckets[$n >= 4 ? '4+' : (string) $n]++;
            }

            // First-ever attempt per user (all time) as a SQL subquery — the
            // first_time/returning classification never loads rows into PHP.
            $firstEverSub = '(SELECT user_id, MIN(created_at) AS first_at FROM exam_attempts GROUP BY user_id) AS fu';

            $firstTimeQuery = DB::table(DB::raw($firstEverSub));
            if ($from) {
                $firstTimeQuery->where('fu.first_at', '>=', $from);
            }
            if ($to) {
                $firstTimeQuery->where('fu.first_at', '<=', $to);
            }
            $firstTime = (int) $firstTimeQuery->count();

            // Returning = first attempt before window start AND >=1 attempt inside.
            // Without a window start, "returning" is undefined -> 0.
            $returning = 0;
            if ($from) {
                $inWindow = DB::table('exam_attempts')->select('user_id');
                if ($to) {
                    $inWindow->where('created_at', '<=', $to);
                }
                $inWindow->where('created_at', '>=', $from);
                $returning = (int) DB::table(DB::raw($firstEverSub))
                    ->where('fu.first_at', '<', $from)
                    ->whereIn('fu.user_id', $inWindow)
                    ->count();
            }

            return [
                'window' => [
                    'date_from' => $from?->toDateString(),
                    'date_to' => $to?->toDateString(),
                ],
                'attempts_per_user_exam' => $buckets,
                'total_user_exam_pairs' => count($dist),
                'first_time_participants' => $firstTime,
                'returning_participants' => $returning,
            ];
        });
    }

    /**
     * GET /admin/bi/dashboard/mode-analytics?date_from=&date_to=
     * Participation + performance grouped by the ACTUAL exam_attempts.mode
     * values (enum: study/test/gaming/real_exam) — nothing hardcoded client-side.
     */
    public function getModeAnalytics(?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$from, $to] = $this->resolveWindow($dateFrom, $dateTo);
        $cacheKey = 'bi_mode_analytics_' . $this->windowKeySuffix($from, $to);

        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () use ($from, $to) {
            return collect($this->attemptMetrics([$from, $to], 'exam_attempts.mode as group_key', 'exam_attempts.mode'))
                ->sortByDesc('total_attempts')
                ->values()
                ->all();
        });
    }

    // ────────────────────────────────────────────────────────────
    //  SECTION 3: STUDENT ANALYTICS
    // ────────────────────────────────────────────────────────────

    public function getUserDistribution(): array
    {
        $cacheKey = 'bi_user_distribution';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            // Users by department (via dept_id FK -> departments table)
            // Uses a derived table subquery instead of closure-based whereExists
            // to avoid ambiguous column reference issues in MySQL strict mode
            $deptColumn = Schema::hasColumn('users', 'dept_id') ? 'dept_id' : 'department_id';
            $byDepartment = DB::table('departments')
                ->join(DB::raw('(SELECT u2.id, u2.' . $deptColumn . ', u2.university, u2.university_id, u2.is_active, u2.is_premium, u2.created_at FROM users u2 INNER JOIN roles r ON r.id = u2.role_id AND r.slug = "student") as users_only'), 'users_only.' . $deptColumn, '=', 'departments.id')
                ->select('departments.id as dept_id', 'departments.name as department_name', 'departments.abbreviation', DB::raw('COUNT(*) as total'))
                ->whereNotNull('users_only.' . $deptColumn)
                ->groupBy('departments.id', 'departments.name', 'departments.abbreviation')
                ->orderByDesc('total')
                ->limit(20)
                ->get()
                ->map(fn($row) => [
                    'dept_id' => (int) $row->dept_id,
                    'department' => $row->department_name,
                    'total_students' => (int) $row->total,
                ])
                ->toArray();

            // Users by university (from users.university string field)
            $byUniversity = [];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'university')) {
                $byUniversity = DB::table('users')
                    ->select('university', DB::raw('COUNT(*) as total'))
                    ->whereNotNull('university')
                    ->where('university', '!=', '')
                    ->whereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('roles')
                            ->whereColumn('roles.id', 'users.role_id')
                            ->where('roles.slug', 'student');
                    })
                    ->groupBy('university')
                    ->orderByDesc('total')
                    ->limit(20)
                    ->get()
                    ->map(fn($row) => [
                        'university' => $row->university,
                        'total_students' => (int) $row->total,
                    ])
                    ->toArray();
            }

            // Users by university_id FK
            $byUniversityFk = [];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id')) {
                // Use raw subquery to avoid ambiguous column issues with closure-based whereExists
                $studentsOnlyUni = DB::raw('(SELECT u2.id, u2.university_id, u2.is_active, u2.is_premium, u2.created_at FROM users u2 INNER JOIN roles r ON r.id = u2.role_id AND r.slug = "student") as users_only_uni');

                $uniIds = DB::table('users')
                    ->select('university_id', DB::raw('COUNT(*) as total'))
                    ->whereNotNull('university_id')
                    ->whereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('roles')
                            ->whereColumn('roles.id', 'users.role_id')
                            ->where('roles.slug', 'student');
                    })
                    ->groupBy('university_id')
                    ->orderByDesc('total')
                    ->limit(20)
                    ->pluck('total', 'university_id');

                $uniIdArray = $uniIds->toArray();
                if (!empty($uniIdArray)) {
                    $universities = University::whereIn('id', array_keys($uniIdArray))
                        ->get()
                        ->keyBy('id');

                    foreach ($uniIds as $id => $total) {
                        $uni = $universities->get($id);
                        $byUniversityFk[] = [
                            'university_id' => (int) $id,
                            'university_name' => $uni?->name_en ?? $uni?->name ?? 'Unknown',
                            'total_students' => (int) $total,
                        ];
                    }
                }
            }

            // User growth - last 24 months only (optimized JOIN, no correlated subquery)
            $userGrowth = DB::table('users')
                ->join('roles', function ($join) {
                    $join->on('roles.id', '=', 'users.role_id')
                         ->where('roles.slug', '=', 'student');
                })
                ->where('users.created_at', '>=', now()->subMonths(24))
                ->select(DB::raw('YEAR(users.created_at) as year, MONTH(users.created_at) as month, COUNT(*) as count'))
                ->groupBy(DB::raw('YEAR(users.created_at)'), DB::raw('MONTH(users.created_at)'))
                ->orderBy(DB::raw('YEAR(users.created_at)'), 'asc')
                ->orderBy(DB::raw('MONTH(users.created_at)'), 'asc')
                ->get()
                ->map(function ($row) {
                    return [
                        'month' => $row->year . '-' . str_pad($row->month, 2, '0', STR_PAD_LEFT),
                        'label' => Carbon::create($row->year, $row->month, 1)->format('M Y'),
                        'count' => (int) $row->count,
                    ];
                })
                ->values()
                ->toArray();

            // Get a cheap student count without plucking IDs
            $totalStudents = DB::table('users')
                ->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('roles')
                        ->whereColumn('roles.id', 'users.role_id')
                        ->where('roles.slug', 'student');
                })
                ->count();

            return [
                'by_department' => $byDepartment,
                'by_university' => $byUniversity,
                'by_university_fk' => $byUniversityFk,
                'user_growth' => $userGrowth,
                'total_students' => $totalStudents,
            ];
        });
    }

    public function getUserGrowth(): array
    {
        $cacheKey = 'bi_user_growth';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            // Use JOIN instead of WHERE EXISTS to eliminate the correlated subquery.
            // With the composite index on (role_id, created_at), this query scans
            // only the student rows within the 24-month window — no full table scan.
            return DB::table('users')
                ->join('roles', function ($join) {
                    $join->on('roles.id', '=', 'users.role_id')
                         ->where('roles.slug', '=', 'student');
                })
                ->where('users.created_at', '>=', now()->subMonths(24))
                ->select(
                    DB::raw('YEAR(users.created_at) as year'),
                    DB::raw('MONTH(users.created_at) as month'),
                    DB::raw('COUNT(*) as count')
                )
                ->groupBy(DB::raw('YEAR(users.created_at)'), DB::raw('MONTH(users.created_at)'))
                ->orderBy(DB::raw('YEAR(users.created_at)'), 'asc')
                ->orderBy(DB::raw('MONTH(users.created_at)'), 'asc')
                ->get()
                ->map(function ($row) {
                    return [
                        'month' => $row->year . '-' . str_pad($row->month, 2, '0', STR_PAD_LEFT),
                        'label' => Carbon::create($row->year, $row->month, 1)->format('M Y'),
                        'count' => (int) $row->count,
                    ];
                })
                ->values()
                ->toArray();
        });
    }


    // ────────────────────────────────────────────────────────────
    //  SECTION 4: UNIVERSITY STATISTICS
    // ────────────────────────────────────────────────────────────

    public function getUniversityStatistics(): array
    {
        $cacheKey = 'bi_university_stats';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            // Shared whereExists subquery for student role check (used inline to avoid closure ambiguity)
            $whereStudent = function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('roles')
                    ->whereColumn('roles.id', 'users.role_id')
                    ->where('roles.slug', 'student');
            };

            $recentCutoff = now()->subDays(90);

            // Get from users.university string field (works on all deployments)
            $stringUniversities = DB::table('users')
                ->select('university', DB::raw('COUNT(*) as total'))
                ->whereNotNull('university')
                ->where('university', '!=', '')
                ->whereExists($whereStudent)
                ->groupBy('university')
                ->orderByDesc('total')
                ->limit(30)
                ->get()
                ->map(function ($row) {
                    return [
                        'name' => $row->university,
                        'total_users' => (int) $row->total,
                    ];
                })
                ->toArray();

            // FK-based university stats — use a derived table for student-only users
            // to avoid ambiguous column references in WHERE EXISTS after LEFT JOIN
            // The date filter on exam_attempts is applied via the LEFT JOIN's ON clause
            // using parameter binding, not string interpolation.
            $universities = [];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id')) {
                $universities = University::leftJoin(DB::raw('(SELECT u.id, u.university_id, u.is_active, u.is_premium, u.phone_number FROM users u INNER JOIN roles r ON r.id = u.role_id AND r.slug = "student") as student_users'), function ($join) {
                        $join->on('student_users.university_id', '=', 'universities.id');
                    })
                    ->leftJoin('exam_attempts as recent_attempts', function ($join) use ($recentCutoff) {
                        $join->on('recent_attempts.user_id', '=', 'student_users.id')
                            ->where('recent_attempts.created_at', '>=', $recentCutoff);
                    })
                    ->select([
                        'universities.id as university_id',
                        DB::raw('COALESCE(universities.name_en, universities.name_am) as name'),
                        'universities.institution_type',
                        DB::raw('COUNT(DISTINCT student_users.id) as total_users'),
                        DB::raw('COUNT(DISTINCT CASE WHEN student_users.is_active = 1 THEN student_users.id END) as active_users'),
                        DB::raw('COUNT(DISTINCT CASE WHEN student_users.is_premium = 1 THEN student_users.id END) as premium_users'),
                        DB::raw('COUNT(DISTINCT CASE WHEN student_users.phone_number IS NOT NULL THEN student_users.id END) as phone_available'),
                        DB::raw('COUNT(DISTINCT recent_attempts.id) as total_attempts'),
                    ])
                    ->groupBy('universities.id', 'universities.name_en', 'universities.name_am', 'universities.institution_type')
                    ->having('total_users', '>', 0)
                    ->orderByDesc('total_users')
                    ->limit(30)
                    ->get()
                    ->map(function ($uni) {
                        return [
                            'university_id' => (int) $uni->university_id,
                            'name' => $uni->name ?? 'Unknown',
                            'type' => $uni->institution_type,
                            'total_users' => (int) $uni->total_users,
                            'active_users' => (int) $uni->active_users,
                            'premium_users' => (int) $uni->premium_users,
                            'phone_available' => (int) $uni->phone_available,
                            'total_attempts' => (int) $uni->total_attempts,
                        ];
                    })
                    ->toArray();
            }

            return [
                'by_relation' => $universities,
                'by_string' => $stringUniversities,
            ];
        });
    }

    // ────────────────────────────────────────────────────────────
    //  SECTION 5: REVENUE INTELLIGENCE
    // ────────────────────────────────────────────────────────────

    public function getRevenueAnalytics(): array
    {
        $cacheKey = 'bi_revenue_analytics';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            $now = Carbon::now();
            $totalStudents = $this->studentQuery()->count();
            $premiumUsers = User::where('is_premium', true)->count();

            // ── Active subscriptions (currently paying) ────────
            $activeSubscriptions = Subscription::where('status', 'active')
                ->where('end_date', '>', $now)
                ->count();

            $freeUsers = $totalStudents - $premiumUsers;

            // ── Lifetime revenue (with table-existence fallback) ──
            $lifetimeRevenue = $this->getApprovedRevenue();

            // ── MRR: SUM of active subscriptions' plan prices ──
            // Committed monthly recurring revenue from currently active subscriptions.
            $currentMrr = (float) Subscription::where('status', 'active')
                ->where('end_date', '>', $now)
                ->leftJoin('plans', 'subscriptions.plan_id', '=', 'plans.id')
                ->sum(DB::raw('COALESCE(plans.price, 0)'));

            // ── Daily revenue (last 30 days) with fallback ──
            $dailyRevenue = [];
            for ($i = 29; $i >= 0; $i--) {
                $date = $now->copy()->subDays($i);
                $dayStart = $date->copy()->startOfDay();
                $dayEnd = $date->copy()->endOfDay();
                $revenue = $this->getApprovedRevenueBetween($dayStart, $dayEnd);
                $dailyRevenue[] = [
                    'date' => $date->format('Y-m-d'),
                    'label' => $date->format('D M d'),
                    'revenue' => round($revenue, 2),
                ];
            }

            // ── Weekly revenue (last 12 weeks) with fallback ──
            $weeklyRevenue = [];
            for ($i = 11; $i >= 0; $i--) {
                $weekStart = $now->copy()->subWeeks($i)->startOfWeek();
                $weekEnd = $now->copy()->subWeeks($i)->endOfWeek();
                $revenue = $this->getApprovedRevenueBetween($weekStart, $weekEnd);
                $weeklyRevenue[] = [
                    'week_start' => $weekStart->format('Y-m-d'),
                    'week_end' => $weekEnd->format('Y-m-d'),
                    'label' => $weekStart->format('M d') . ' — ' . $weekEnd->format('M d'),
                    'revenue' => round($revenue, 2),
                ];
            }

            // ── Monthly revenue (last 12 months) with fallback ──
            $monthlyRevenue = [];
            for ($i = 11; $i >= 0; $i--) {
                $date = $now->copy()->subMonths($i);
                $monthStart = $date->copy()->startOfMonth();
                $monthEnd = $date->copy()->endOfMonth();
                $revenue = $this->getApprovedRevenueBetween($monthStart, $monthEnd);
                $monthlyRevenue[] = [
                    'month' => $date->format('Y-m'),
                    'label' => $date->format('M Y'),
                    'revenue' => round($revenue, 2),
                ];
            }

            // ── Average plan price ────────────────────────────
            $avgPlanPrice = (float) Plan::where('is_active', true)->where('price', '>', 0)->avg('price') ?? 0;

            // ── Projected next month: current MRR × growth ────
            $growthRate = 1.1;
            $projectedNextMonth = round($currentMrr * $growthRate, 2);

            // ── Revenue by plan (with fallback) ───
            $revenueByPlan = $this->getRevenueByPlan();

            // ── Paying subscribers (with fallback) ──
            $payingSubscribers = $this->getPayingSubscribersCount();

            // ── Pending payment value (from pending subscription_payments, NOT revenue) ──
            $pendingPayments = (float) SubscriptionPayment::where('status', 'pending')
                ->sum('amount');

            // ── ARPU ──────────────────────────────────────────
            $monthlyArpu = $activeSubscriptions > 0 ? round($currentMrr / $activeSubscriptions, 2) : 0;
            $lifetimeArpu = $totalStudents > 0 ? round($lifetimeRevenue / $totalStudents, 2) : 0;
            $payingArpu = $payingSubscribers > 0 ? round($lifetimeRevenue / $payingSubscribers, 2) : 0;

            // ── Churn ─────────────────────────────────────────
            $thirtyDaysAgo = $now->copy()->subDays(30);
            $churnedCount = Subscription::whereIn('status', ['expired', 'cancelled'])
                ->where('updated_at', '>=', $thirtyDaysAgo)
                ->count();
            $activeAtStart = max(1, $activeSubscriptions + $churnedCount);
            $monthlyChurnRate = round(($churnedCount / $activeAtStart) * 100, 2);

            // ── Projected annual ──────────────────────────────
            $projectedAnnualRevenue = round($projectedNextMonth * 12, 2);
            $annualRunRate = $activeSubscriptions > 0 ? round($currentMrr * 12, 2) : 0;

            // ── CLV ───────────────────────────────────────────
            $customerLifetimeValue = $payingSubscribers > 0
                ? round($lifetimeRevenue / $payingSubscribers, 2)
                : 0;

            return [
                // KPI card values
                'current_mrr' => round($currentMrr, 2),
                'lifetime_revenue' => round($lifetimeRevenue, 2),
                'pending_revenue' => round($pendingPayments, 2),
                'projected_next_month' => $projectedNextMonth,
                // User counts
                'total_students' => $totalStudents,
                'free_users' => $freeUsers,
                'premium_users' => $premiumUsers,
                'active_premium_subscribers' => $activeSubscriptions,
                'paying_subscribers' => $payingSubscribers,
                'conversion_rate' => $totalStudents > 0 ? round(($premiumUsers / $totalStudents) * 100, 1) : 0,
                // Revenue breakdowns
                'daily_revenue' => $dailyRevenue,
                'weekly_revenue' => $weeklyRevenue,
                'monthly_revenue' => $monthlyRevenue,
                'revenue_by_plan' => $revenueByPlan,
                // Averages
                'avg_subscription_price' => round($avgPlanPrice, 2),
                // KPIs
                'arpu' => [
                    'monthly' => $monthlyArpu,
                    'lifetime' => $lifetimeArpu,
                    'per_paying_user' => $payingArpu,
                ],
                'churn' => [
                    'monthly_rate_percent' => $monthlyChurnRate,
                    'churned_last_30_days' => $churnedCount,
                    'active_subscriptions' => $activeSubscriptions,
                ],
                'projected' => [
                    'next_month' => $projectedNextMonth,
                    'annual_run_rate' => $annualRunRate,
                    'projected_annual_revenue' => $projectedAnnualRevenue,
                ],
                'customer_lifetime_value' => $customerLifetimeValue,
            ];
        });
    }

    // ────────────────────────────────────────────────────────────
    //  SECTION 6: MARKETING ANALYTICS
    // ────────────────────────────────────────────────────────────

    /**
     * Get a downloadable student list for marketing campaigns,
     * grouped by university and department.
     */
    public function getMarketingStudentList(array $filters = []): array
    {
        $query = $this->studentQuery()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '');

        // Filter by university (FK guard)
        if (!empty($filters['university_id']) && \Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id')) {
            $query->where('university_id', $filters['university_id']);
        }

        // Filter by department (dept_id FK)
        if (!empty($filters['department_id'])) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'dept_id')) {
                $query->where('dept_id', $filters['department_id']);
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn('users', 'department_id')) {
                $query->where('department_id', $filters['department_id']);
            }
        }

        // Filter by subscription type
        if (!empty($filters['subscription'])) {
            if ($filters['subscription'] === 'premium') {
                $query->where('is_premium', true);
            } elseif ($filters['subscription'] === 'free') {
                $query->where('is_premium', false);
            }
        }

        $orderByUniversity = \Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id') ? 'university_id' : 'university';
        $orderByDepartment = \Illuminate\Support\Facades\Schema::hasColumn('users', 'dept_id') ? 'dept_id' : (\Illuminate\Support\Facades\Schema::hasColumn('users', 'department_id') ? 'department_id' : 'department');
        $students = $query->orderBy($orderByUniversity)->orderBy($orderByDepartment)->get();

        $result = $students->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone_number,
                'department' => $user->dept?->name ?? $user->department?->name ?? $user->department,
                'university' => $user->university?->name_en ?? $user->university?->name ?? $user->university,
                'subscription_status' => $user->is_premium ? 'premium' : 'free',
                'registration_date' => $user->created_at?->toDateString(),
            ];
        });

        return [
            'total' => $result->count(),
            'data' => $result->toArray(),
        ];
    }

    public function getMarketingAnalytics(): array
    {
        $cacheKey = 'bi_marketing_analytics';
        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () {
            if (!Schema::hasColumn('users', 'registration_source')) {
                return $this->getMockMarketingData();
            }

            $sources = $this->studentQuery()
                ->select('registration_source',
                    DB::raw('COUNT(*) as total_users'),
                    DB::raw('SUM(CASE WHEN is_premium = 1 THEN 1 ELSE 0 END) as premium_users'))
                ->whereNotNull('registration_source')
                ->groupBy('registration_source')
                ->orderByDesc('total_users')
                ->get();

            if ($sources->isEmpty()) {
                return $this->getMockMarketingData();
            }

            $result = [];
            foreach ($sources as $source) {
                $conversionRate = $source->total_users > 0
                    ? round(($source->premium_users / $source->total_users) * 100, 1)
                    : 0;

                $result[] = [
                    'source' => $source->registration_source,
                    'total_users' => (int) $source->total_users,
                    'premium_users' => (int) $source->premium_users,
                    'conversion_rate' => $conversionRate,
                ];
            }

            return $result;
        });
    }

    private function getMockMarketingData(): array
    {
        return [
            ['source' => 'Organic', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
            ['source' => 'Referral', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
            ['source' => 'Telegram', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
            ['source' => 'Google', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
            ['source' => 'Facebook', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
            ['source' => 'TikTok', 'total_users' => 0, 'premium_users' => 0, 'conversion_rate' => 0],
        ];
    }

    // ────────────────────────────────────────────────────────────
    //  SECTION 7: USER DIRECTORY
    // ────────────────────────────────────────────────────────────

    public function getUserDirectory(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $query = $this->studentQuery();

        // Eager load only relationships whose FK columns exist
        $eagerLoads = ['subscriptions.plan', 'studentExamPreferences'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id')) {
            $eagerLoads[] = 'university';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'department_id')) {
            $eagerLoads[] = 'department';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'dept_id')) {
            $eagerLoads[] = 'dept';
        }
        $query->with($eagerLoads);

        // Search by name or phone
        if (!empty($filters['q'])) {
            $search = $filters['q'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        // Optimization: Eager load necessary relations and counts
        $query->with(array_merge($eagerLoads, ['subscriptions.plan', 'studentExamPreferences.category', 'latestExamAttempt', 'latestActivityLog']))
              ->withCount('examAttempts');

        // Filter by university (FK or string)
        if (!empty($filters['university_id']) && \Illuminate\Support\Facades\Schema::hasColumn('users', 'university_id')) {
            $query->where('university_id', $filters['university_id']);
        }
        if (!empty($filters['university'])) {
            $query->where('university', 'like', "%{$filters['university']}%");
        }

        // Filter by department (via dept_id FK)
        if (!empty($filters['department'])) {
            $query->whereHas('dept', function ($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['department']}%")
                  ->orWhere('abbreviation', 'like', "%{$filters['department']}%");
            });
        }
        // Also support department_id filter
        if (!empty($filters['department_id'])) {
            $query->where('dept_id', $filters['department_id']);
        }

        // Filter by registration date range
        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // Filter by subscription type
        if (!empty($filters['subscription'])) {
            if ($filters['subscription'] === 'premium') {
                $query->where('is_premium', true);
            } elseif ($filters['subscription'] === 'free') {
                $query->where('is_premium', false);
            }
        }

        // Filter by registration source (marketing)
        if (!empty($filters['registration_source']) && \Illuminate\Support\Facades\Schema::hasColumn('users', 'registration_source')) {
            $query->where('registration_source', $filters['registration_source']);
        }

        $total = $query->count();
        $users = $query->orderBy('created_at', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $result = $users->map(function ($user) {
            // Get last activity
            $lastActivity = $user->latestActivityLog?->created_at?->toISOString();
            $lastAttempt = $user->latestExamAttempt;

            // Get active subscription with plan details
            $activeSub = $user->subscriptions
                ->where('status', 'active')
                ->where('end_date', '>', now())
                ->first();

            // Compute days left if premium
            $daysLeft = null;
            if ($activeSub && $activeSub->end_date) {
                $daysLeft = max(0, (int) now()->diffInDays($activeSub->end_date, false));
            } elseif ($user->premium_expires_at && $user->is_premium) {
                $daysLeft = max(0, (int) now()->diffInDays($user->premium_expires_at, false));
            }

            // Get exam preferences with category names
            $preferences = $user->studentExamPreferences->map(function ($pref) {
                return [
                    'category_id' => $pref->category_id,
                    'category_name' => $pref->category?->name ?? $pref->category?->category_name ?? 'Unknown',
                    'preferred_difficulty' => $pref->preferred_difficulty,
                    'preferred_topics' => $pref->preferred_topics,
                ];
            })->values()->toArray();

            $universityName = is_string($user->university) 
                ? $user->university 
                : ($user->university?->name_en ?? $user->university?->name ?? null);

            // dept relationship is already eager-loaded above

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone_number,
                'dept_id' => $user->dept_id,
                'department' => $user->dept?->name ?? $user->department,
                'department_name' => $user->dept?->name ?? $user->department,
                'university' => $universityName,
                'university_name' => $universityName,
                'registration_date' => $user->created_at?->toISOString(),
                'subscription_status' => $user->is_premium ? 'premium' : 'free',
                'subscription_plan_name' => $activeSub?->plan?->name ?? ($user->is_premium ? 'Premium' : null),
                'subscription_start_date' => $activeSub?->start_date?->toISOString(),
                'subscription_expiry_date' => $activeSub?->end_date?->toISOString() ?? $user->premium_expires_at?->toISOString(),
                'subscription_days_left' => $daysLeft,
                'premium_expires_at' => $user->premium_expires_at?->toISOString(),
                'is_active' => $user->is_active,
                'registration_source' => $user->registration_source,
                'last_activity_at' => $lastActivity,
                'last_attempt_at' => $lastAttempt?->created_at?->toISOString(),
                'total_attempts' => $user->exam_attempts_count,
                'exam_preferences' => $preferences,
            ];
        });

        $lastPage = max(1, (int) ceil($total / $perPage));
        return [
            'data' => $result->toArray(),
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => $lastPage,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    // ────────────────────────────────────────────────────────────
    //  BONUS: GET ALL METRICS IN ONE CALL (for dashboard)

    /**
     * GET /admin/bi/dashboard/top-exams
     * Most-attempted exams. C-7 aware: pass/fail uses the snapshotted
     * pass_mark/passed when present, falling back to exam config.
     */
    public function getTopExams(int $limit = 10): array
    {
        return $this->cacheOrCompute('bi_top_exams_' . $limit, self::CACHE_TTL, function () use ($limit) {
            $rows = $this->attemptMetrics(
                [null, null],
                'exam_attempts.exam_id as group_key',
                'exam_attempts.exam_id',
                fn ($q) => $q->orderByDesc('total_attempts')->limit($limit)
            );

            $exams = Exam::with('category')
                ->whereIn('id', collect($rows)->pluck('key')->all())
                ->get()
                ->keyBy('id');

            return collect($rows)
                ->map(function ($row) use ($exams) {
                    $exam = $exams->get($row['key']);
                    return [
                        'exam_id' => (int) $row['key'],
                        'exam_title' => $exam?->exam_title ?? 'Deleted Exam',
                        'category_name' => $exam?->category?->name ?? 'Unknown',
                        'total_attempts' => $row['total_attempts'],
                        'is_active' => (bool) ($exam?->is_active ?? false),
                    ];
                })
                ->values()
                ->all();
        });
    }

    /**
     * GET /admin/bi/dashboard/top-categories
     * Categories ranked by attempts with unique students.
     */
    public function getTopExamCategories(int $limit = 10): array
    {
        return $this->cacheOrCompute('bi_top_categories_' . $limit, self::CACHE_TTL, function () use ($limit) {
            $rows = $this->attemptMetrics(
                [null, null],
                'exams.category_id as group_key',
                'exams.category_id',
                fn ($q) => $q->orderByDesc('total_attempts')->limit($limit)
            );

            $cats = ExamCategory::whereIn('id', collect($rows)->pluck('key')->all())
                ->withCount('exams')
                ->get()
                ->keyBy('id');

            return collect($rows)
                ->map(function ($row) use ($cats) {
                    $cat = $cats->get($row['key']);
                    return [
                        'id' => (int) $row['key'],
                        'name' => $cat?->name ?? 'Unknown',
                        'slug' => $cat?->slug,
                        'total_exams' => (int) ($cat?->exams_count ?? 0),
                        'total_attempts' => $row['total_attempts'],
                        'unique_students' => $row['unique_students'],
                    ];
                })
                ->values()
                ->all();
        });
    }

    /**
     * GET /admin/bi/dashboard/top-departments
     * Per-department participation joined with student counts — the
     * DepartmentStat contract consumed by the CMS.
     */
    public function getTopDepartments(int $limit = 10): array
    {
        return $this->cacheOrCompute('bi_top_departments_' . $limit, self::CACHE_TTL, function () use ($limit) {
            $rows = $this->attemptMetrics(
                [null, null],
                'exams.department_id as group_key',
                'exams.department_id',
                fn ($q) => $q->whereNotNull('exams.department_id')->orderByDesc('total_attempts')->limit($limit)
            );

            // Student / active / premium counts per department (students only).
            $deptIdKey = Schema::hasColumn('users', 'dept_id') ? 'dept_id' : 'department_id';
            $studentStats = DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->where('roles.slug', 'student')
                ->selectRaw("users.{$deptIdKey} as dept_id, COUNT(*) as total_students")
                ->selectRaw("SUM(CASE WHEN users.is_active = 1 THEN 1 ELSE 0 END) as active_users")
                ->selectRaw("SUM(CASE WHEN users.is_premium = 1 THEN 1 ELSE 0 END) as premium_users")
                ->whereNotNull("users.{$deptIdKey}")
                ->groupBy("users.{$deptIdKey}")
                ->get()
                ->keyBy('dept_id');

            $departments = Department::whereIn('id', collect($rows)->pluck('key')->all())
                ->get()
                ->keyBy('id');

            // Departments with students but no attempts still belong in the
            // CMS table (0 attempts), so seed from student stats too.
            $keys = collect($rows)->pluck('key')
                ->merge($studentStats->keys())
                ->unique()
                ->take($limit);

            return $keys
                ->map(function ($deptId) use ($rows, $studentStats, $departments) {
                    $row = collect($rows)->firstWhere('key', (int) $deptId) ?? ['total_attempts' => 0];
                    $dept = $departments->get($deptId);
                    $stats = $studentStats->get($deptId);

                    return [
                        'department' => $dept?->name ?? 'Unknown',
                        'total_students' => (int) ($stats->total_students ?? 0),
                        'total_attempts' => $row['total_attempts'],
                        'active_users' => (int) ($stats->active_users ?? 0),
                        'premium_users' => (int) ($stats->premium_users ?? 0),
                    ];
                })
                ->sortByDesc('total_attempts')
                ->values()
                ->all();
        });
    }

    /**
     * GET /admin/bi/dashboard/department-analytics?date_from=&date_to=
     * Phase 2 windowed participation + performance per department
     * (snapshot-aware pass/fail, same semantics as exam/category analytics).
     */
    public function getDepartmentAnalytics(?string $dateFrom = null, ?string $dateTo = null, int $limit = 50): array
    {
        [$from, $to] = $this->resolveWindow($dateFrom, $dateTo);
        $cacheKey = 'bi_department_analytics_' . $this->windowKeySuffix($from, $to) . '_' . $limit;

        return $this->cacheOrCompute($cacheKey, self::CACHE_TTL, function () use ($from, $to, $limit) {
            $rows = $this->attemptMetrics(
                [$from, $to],
                'exams.department_id as group_key',
                'exams.department_id',
                fn ($q) => $q->whereNotNull('exams.department_id')
            );

            $depts = Department::whereIn('id', collect($rows)->pluck('key')->all())
                ->get()
                ->keyBy('id');

            return collect($rows)
                ->map(function ($row) use ($depts) {
                    $dept = $depts->get($row['key']);
                    $row['department_name'] = $dept?->name ?? 'Unknown';
                    return $row;
                })
                ->sortByDesc('total_attempts')
                ->take($limit)
                ->values()
                ->all();
        });
    }
    // ────────────────────────────────────────────────────────────

    public function getAllMetrics(): array
    {
        return [
            'summary' => $this->getSummary(),
            'top_exams' => $this->getTopExams(),
            'top_categories' => $this->getTopExamCategories(),
            'top_departments' => $this->getTopDepartments(),
            'user_distribution' => $this->getUserDistribution(),
            'university_statistics' => $this->getUniversityStatistics(),
            'revenue' => $this->getRevenueAnalytics(),
            'marketing' => $this->getMarketingAnalytics(),
            // Phase 2: windowed participation & performance (null window = all time)
            'exam_analytics' => $this->getExamAnalytics(),
            'category_analytics' => $this->getCategoryAnalytics(),
            'department_analytics' => $this->getDepartmentAnalytics(),
            'mode_analytics' => $this->getModeAnalytics(),
            'retakes' => $this->getRetakeAnalytics(),
        ];
    }
}
