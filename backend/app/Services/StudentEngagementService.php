<?php

namespace App\Services;

use App\Models\Role;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Student Engagement & Activity Analytics.
 *
 * Single source of truth for "how many UNIQUE students were actually active
 * during a period". Derives all engagement from existing authoritative domain
 * records — no dedicated analytics table, no frontend tracking, no duplicate
 * event writes.
 *
 * OFFICIAL DEFINITION (platform-wide):
 *   An Active Student is a unique registered student (users.role_id = student)
 *   who performs at least one successful, meaningful, authenticated product or
 *   learning engagement action during the selected reporting period.
 *   Always COUNT(DISTINCT user_id) — never COUNT(rows).
 *
 * QUALIFYING SOURCES (all pre-existing business records):
 *   exams          → exam_attempts          (start_time / completed_at)
 *   short_notes    → user_activity_logs where activity_type = 'short_note_view'
 *                    (deduped per user+note+day by the DISTINCT-count and by
 *                    the per-bucket aggregates)
 *   study_plans    → study_plans            (created_at)
 *   study_sessions → study_sessions         (started_at)
 *   quizzes        → study_quizzes          (created_at)
 *
 * LOGIN is tracked but NEVER counts as Active (see self::LOGIN_*).
 *
 * TIMEZONE: config/app.php timezone = UTC. All period math is UTC.
 * WEEK: Monday → Sunday platform-wide (Carbon::MONDAY, weekStartsAt).
 *
 * All aggregation happens in SQL (COUNT DISTINCT / GROUP BY / indexed date
 * filtering) — no PHP-side iteration over result sets.
 */
class StudentEngagementService
{
    public const ROLE_SLUG_STUDENT = 'student';

    /** Distinct activity sources — mirrors the per-feature union below. */
    public const FEATURES = ['exams', 'short_notes', 'study_plans', 'study_sessions', 'quizzes'];

    public const LOGIN_TYPE = 'login';

    /** Analytics responses may be cached very briefly; dashboard stays fresh. */
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Resolve a reporting period from request-style parameters into concrete
     * UTC boundaries. One place owns date logic — no controller duplicates it.
     *
     * @param  string|null  $period  today|yesterday|this_week|last_week|this_month|last_month|this_year|last_year|custom
     * @param  string|null  $startDate  Y-m-d (custom only, inclusive)
     * @param  string|null  $endDate  Y-m-d (custom only, inclusive)
     * @return array{type:string,start:CarbonImmutable,end:CarbonImmutable,prev_start:CarbonImmutable,prev_end:CarbonImmutable}
     */
    public function resolvePeriod(?string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        // Monday → Sunday weeks, platform convention.
        $thisWeekStart = $now->startOfWeek(Carbon::MONDAY);
        $thisMonthStart = $now->startOfMonth();
        $thisYearStart = $now->startOfYear();

        switch ($period) {
            case 'yesterday':
                $start = $now->subDay()->startOfDay();
                $end = $now->subDay()->endOfDay();
                break;
            case 'this_week':
                $start = $thisWeekStart->startOfDay();
                $end = $now->endOfDay();
                break;
            case 'last_week':
                $start = $thisWeekStart->subWeek()->startOfDay();
                $end = $thisWeekStart->subDay()->endOfDay(); // Sunday 23:59:59
                break;
            case 'this_month':
                $start = $thisMonthStart->startOfDay();
                $end = $now->endOfDay();
                break;
            case 'last_month':
                $start = $thisMonthStart->subMonth()->startOfDay();
                $end = $thisMonthStart->subDay()->endOfDay();
                break;
            case 'this_year':
                $start = $thisYearStart->startOfDay();
                $end = $now->endOfDay();
                break;
            case 'last_year':
                $start = $thisYearStart->subYear()->startOfDay();
                $end = $thisYearStart->subDay()->endOfDay();
                break;
            case 'custom':
                $start = CarbonImmutable::parse($startDate ?: $now->toDateString(), config('app.timezone'))->startOfDay();
                $end = CarbonImmutable::parse($endDate ?: $start->toDateString(), config('app.timezone'))->endOfDay();
                if ($end->lessThan($start)) {
                    [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
                }
                break;
            case 'today':
            default:
                $start = $now->startOfDay();
                $end = $now->endOfDay();
                $period = 'today';
                break;
        }

        // Previous comparison window has identical length, immediately before.
        $lengthInSeconds = $end->diffInSeconds($start) + 1;
        $prevEnd = $start->subSecond();
        $prevStart = $prevEnd->subSeconds($lengthInSeconds - 1)->startOfDay();

        return [
            'type' => $period,
            'start' => $start,
            'end' => $end,
            'prev_start' => $prevStart,
            'prev_end' => $prevEnd,
        ];
    }

    /**
     * SQL fragment producing (user_id, occurred_at) rows for every qualifying
     * activity. Each branch selects from an existing authoritative record.
     * Raw union so it can be wrapped by whichever aggregate is needed.
     */
    private function activityUnionSql(string $occurredExpr = 'occurred_at'): string
    {
        return implode(' UNION ALL ', [
            // Exams: real attempts by students. Attempt start = engagement;
            // completed_at covered too so grading late does not lose the row.
            "SELECT user_id, COALESCE(completed_at, start_time, created_at) AS {$occurredExpr}
                FROM exam_attempts
                WHERE deleted_at IS NULL AND start_time IS NOT NULL",

            // Short notes: the protected viewer logs short_note_view per open.
            // Dedupe to one row per user+note+day at the SQL level.
            // (No soft-deletes column on this table.)
            "SELECT user_id, MIN(created_at) AS {$occurredExpr}
                FROM user_activity_logs
                WHERE activity_type = 'short_note_view'
                GROUP BY user_id, DATE(created_at), reference_id",

            // Study plans: creation is a deliberate learning action.
            // (No soft deletes on this table.)
            "SELECT student_id AS user_id, created_at AS {$occurredExpr}
                FROM study_plans",

            // Study sessions: starting a session is meaningful engagement.
            "SELECT user_id, started_at AS {$occurredExpr}
                FROM study_sessions
                WHERE deleted_at IS NULL AND started_at IS NOT NULL",

            // Quizzes: generated/completed study quizzes.
            // (No soft deletes on this table.)
            "SELECT student_id AS user_id, created_at AS {$occurredExpr}
                FROM study_quizzes",
        ]);
    }

    /** Students = users with the student role (single authoritative role map). */
    private function studentIdsSubquery(): string
    {
        return '(SELECT id FROM users WHERE role_id = (SELECT id FROM roles WHERE slug = ?) AND deleted_at IS NULL)';
    }

    /**
     * Wrap the union with scope + time bounds.
     *
     * @return array{0:string,1:array} [sql, bindings]
     */
    private function scopedActivitySql(CarbonImmutable $start, CarbonImmutable $end, ?int $universityId = null, ?int $departmentId = null): array
    {
        $union = $this->activityUnionSql();
        $sql = "SELECT user_id, occurred_at FROM ({$union}) AS acts
                WHERE acts.occurred_at BETWEEN ? AND ?
                AND acts.user_id IN {$this->studentIdsSubquery()}";

        // Bindings follow textual order: time bounds first, then role slug.
        $bindings = [$start->toDateTimeString(), $end->toDateTimeString(), self::ROLE_SLUG_STUDENT];

        // Optional dimension filters (§31): constrain the students, not the
        // activity rows, so the scope stays a single coherent subquery.
        if ($universityId !== null) {
            $sql .= ' AND acts.user_id IN (SELECT id FROM users WHERE university_id = ?)';
            $bindings[] = $universityId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND acts.user_id IN (SELECT id FROM users WHERE department_id = ?)';
            $bindings[] = $departmentId;
        }

        return [$sql, $bindings];
    }

    /** Extract [university_id, department_id] from a filter array (null = all). */
    private function dimensionFilters(array $filters): array
    {
        return [
            isset($filters['university_id']) && $filters['university_id'] ? (int) $filters['university_id'] : null,
            isset($filters['department_id']) && $filters['department_id'] ? (int) $filters['department_id'] : null,
        ];
    }

    /** Distinct active students in the window. */
    public function activeStudents(CarbonImmutable $start, CarbonImmutable $end, array $filters = []): int
    {
        [$universityId, $departmentId] = $this->dimensionFilters($filters);
        [$sql, $bindings] = $this->scopedActivitySql($start, $end, $universityId, $departmentId);

        return (int) DB::selectOne("SELECT COUNT(DISTINCT user_id) AS c FROM ({$sql}) x", $bindings)->c;
    }

    /** Total qualifying activity rows (per-source dedupe applied for notes). */
    public function totalActivities(CarbonImmutable $start, CarbonImmutable $end, array $filters = []): int
    {
        [$universityId, $departmentId] = $this->dimensionFilters($filters);
        [$sql, $bindings] = $this->scopedActivitySql($start, $end, $universityId, $departmentId);

        return (int) DB::selectOne("SELECT COUNT(*) AS c FROM ({$sql}) x", $bindings)->c;
    }

    /** Registered students as of the END of the period. */
    public function registeredStudents(CarbonImmutable $asOf, array $filters = []): int
    {
        [$universityId, $departmentId] = $this->dimensionFilters($filters);

        $sql = 'SELECT COUNT(*) AS c FROM users WHERE role_id = (SELECT id FROM roles WHERE slug = ?) AND deleted_at IS NULL AND created_at <= ?';
        $bindings = [self::ROLE_SLUG_STUDENT, $asOf->toDateTimeString()];

        if ($universityId !== null) {
            $sql .= ' AND university_id = ?';
            $bindings[] = $universityId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND department_id = ?';
            $bindings[] = $departmentId;
        }

        return (int) DB::selectOne($sql, $bindings)->c;
    }

    /** Students who registered within the window. */
    public function newStudents(CarbonImmutable $start, CarbonImmutable $end, array $filters = []): int
    {
        [$universityId, $departmentId] = $this->dimensionFilters($filters);

        $sql = 'SELECT COUNT(*) AS c FROM users WHERE role_id = (SELECT id FROM roles WHERE slug = ?) AND deleted_at IS NULL AND created_at BETWEEN ? AND ?';
        $bindings = [self::ROLE_SLUG_STUDENT, $start->toDateTimeString(), $end->toDateTimeString()];

        if ($universityId !== null) {
            $sql .= ' AND university_id = ?';
            $bindings[] = $universityId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND department_id = ?';
            $bindings[] = $departmentId;
        }

        return (int) DB::selectOne($sql, $bindings)->c;
    }

    /** Logged-in students (auth events) — reported separately, never "Active". */
    public function loggedInStudents(CarbonImmutable $start, CarbonImmutable $end, array $filters = []): int
    {
        [$universityId, $departmentId] = $this->dimensionFilters($filters);

        $sql = "SELECT COUNT(DISTINCT user_id) AS c FROM user_activity_logs
             WHERE activity_type = ? AND created_at BETWEEN ? AND ?
             AND user_id IN (SELECT id FROM users WHERE role_id = (SELECT id FROM roles WHERE slug = ?) AND deleted_at IS NULL";
        $bindings = [self::LOGIN_TYPE, $start->toDateTimeString(), $end->toDateTimeString(), self::ROLE_SLUG_STUDENT];

        if ($universityId !== null) {
            $sql .= ' AND university_id = ?';
            $bindings[] = $universityId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND department_id = ?';
            $bindings[] = $departmentId;
        }
        $sql .= ')';

        return (int) DB::selectOne($sql, $bindings)->c;
    }

    /** Activity rate guarded against division by zero — never NaN/Infinity. */
    public function activityRate(int $active, int $registered): float
    {
        if ($registered <= 0) {
            return 0.0;
        }

        return round(($active / $registered) * 100, 1);
    }

    /**
     * Percentage change between periods; explicit handling for previous = 0:
     *   current > 0 → 100 (from nothing to something)
     *   current = 0 → 0 (no movement)
     * Never NaN/Infinity.
     */
    public function changePercentage(int $current, int $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * GROUP BY rollup of active students against a user attribute column.
     * Single grouped query — no per-group loops (N+1 prevention, §41).
     *
     * @return array<int, array{user_id:int, total:int}>
     */
    private function activeCountsByUserColumn(string $userColumn, CarbonImmutable $start, CarbonImmutable $end): array
    {
        [$sql, $bindings] = $this->scopedActivitySql($start, $end);

        $rows = DB::select(
            "SELECT u.{$userColumn} AS group_id, COUNT(DISTINCT acts.user_id) AS total
             FROM ({$sql}) acts
             JOIN users u ON u.id = acts.user_id
             GROUP BY u.{$userColumn}",
            $bindings
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->group_id] = ['group_id' => (int) $row->group_id, 'total' => (int) $row->total];
        }

        return $out;
    }

    /**
     * Overall summary block — everything the overview card grid needs.
     */
    public function overview(array $period, array $filters = []): array
    {
        [$start, $end, $prevStart, $prevEnd] = [
            $period['start'], $period['end'], $period['prev_start'], $period['prev_end'],
        ];

        $cacheKey = 'eng:ov:'.md5($start->toDateTimeString().$end->toDateTimeString().json_encode($filters));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($start, $end, $prevStart, $prevEnd, $period, $filters) {
            $registered = $this->registeredStudents($end, $filters);
            $active = $this->activeStudents($start, $end, $filters);
            $prevActive = $this->activeStudents($prevStart, $prevEnd, $filters);

            [$sql, $bindings] = $this->scopedActivitySql($start, $end);

            $activeDepartments = (int) DB::selectOne(
                "SELECT COUNT(DISTINCT u.department_id) AS c
                 FROM ({$sql}) acts JOIN users u ON u.id = acts.user_id
                 WHERE u.department_id IS NOT NULL",
                $bindings
            )->c;

            $activeUniversities = (int) DB::selectOne(
                "SELECT COUNT(DISTINCT u.university_id) AS c
                 FROM ({$sql}) acts JOIN users u ON u.id = acts.user_id
                 WHERE u.university_id IS NOT NULL",
                $bindings
            )->c;

            return [
                'period' => [
                    'type' => $period['type'],
                    'start' => $start->toDateString(),
                    'end' => $end->toDateString(),
                ],
                'summary' => [
                    'registered_students' => $registered,
                    'active_students' => $active,
                    'inactive_students' => max(0, $registered - $active),
                    'new_students' => $this->newStudents($start, $end, $filters),
                    'total_activities' => $this->totalActivities($start, $end, $filters),
                    'logged_in_students' => $this->loggedInStudents($start, $end, $filters),
                    'active_departments' => $activeDepartments,
                    'active_universities' => $activeUniversities,
                ],
                'comparison' => [
                    'previous_period_active_students' => $prevActive,
                    'change_percentage' => $this->changePercentage($active, $prevActive),
                ],
            ];
        });
    }

    /**
     * Shared engine for the department / university tables: one grouped query
     * for the period, one for the previous period, then outer-join against the
     * full group list. Supports the "Unknown" bucket for unassigned students.
     */
    private function groupTable(string $table, string $nameExpr, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $prevStart, CarbonImmutable $prevEnd): array
    {
        [$sql, $bindings] = $this->scopedActivitySql($start, $end);
        [$prevSql, $prevBindings] = $this->scopedActivitySql($prevStart, $prevEnd);

        // users FK column pointing at the dimension table.
        $fk = $table === 'departments' ? 'department_id' : 'university_id';

        $registeredRows = DB::select(
            "SELECT g.id AS group_id, {$nameExpr} AS group_name, COUNT(u.id) AS registered
             FROM {$table} g
             LEFT JOIN users u ON u.{$fk} = g.id
                AND u.role_id = (SELECT id FROM roles WHERE slug = ?) AND u.deleted_at IS NULL
             GROUP BY g.id, group_name",
            [self::ROLE_SLUG_STUDENT]
        );

        $currentRows = DB::select(
            "SELECT u.{$fk} AS group_id,
                    COUNT(DISTINCT acts.user_id) AS active, COUNT(*) AS activities
             FROM ({$sql}) acts JOIN users u ON u.id = acts.user_id
             WHERE u.{$fk} IS NOT NULL
             GROUP BY group_id",
            $bindings
        );

        $prevRows = DB::select(
            "SELECT u.{$fk} AS group_id,
                    COUNT(DISTINCT acts.user_id) AS active
             FROM ({$prevSql}) acts JOIN users u ON u.id = acts.user_id
             WHERE u.{$fk} IS NOT NULL
             GROUP BY group_id",
            $prevBindings
        );

        $registeredMap = [];
        foreach ($registeredRows as $r) {
            $registeredMap[(int) $r->group_id] = $r;
        }
        $activeMap = [];
        foreach ($currentRows as $r) {
            $activeMap[(int) $r->group_id] = $r;
        }
        $prevMap = [];
        foreach ($prevRows as $r) {
            $prevMap[(int) $r->group_id] = (int) $r->active;
        }

        // Groups with registered students but no row in the dimension table
        // (deleted dimension, stray id) still get counted under Unknown.
        $orphanRegistered = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM users u
             WHERE u.role_id = (SELECT id FROM roles WHERE slug = ?) AND u.deleted_at IS NULL
             AND u.{$fk} IS NOT NULL
             AND NOT EXISTS (SELECT 1 FROM {$table} g WHERE g.id = u.{$fk})",
            [self::ROLE_SLUG_STUDENT]
        )->c;

        $rows = [];
        foreach ($registeredMap as $groupId => $r) {
            $registered = (int) $r->registered;
            $active = (int) ($activeMap[$groupId]->active ?? 0);
            $prevActive = $prevMap[$groupId] ?? 0;

            $rows[] = [
                'id' => $groupId,
                'name' => $r->group_name,
                'registered_students' => $registered,
                'active_students' => $active,
                'inactive_students' => max(0, $registered - $active),
                'activity_rate' => $this->activityRate($active, $registered),
                'total_activities' => (int) ($activeMap[$groupId]->activities ?? 0),
                'previous_period_active_students' => $prevActive,
                'change_percentage' => $this->changePercentage($active, $prevActive),
            ];
        }

        // Unknown bucket: students with NULL dimension or orphaned dimension id.
        $nullRegistered = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM users u
             WHERE u.role_id = (SELECT id FROM roles WHERE slug = ?) AND u.deleted_at IS NULL
             AND u.{$fk} IS NULL",
            [self::ROLE_SLUG_STUDENT]
        )->c;

        $unknownActive = (int) DB::selectOne(
            "SELECT COUNT(DISTINCT acts.user_id) AS c
             FROM ({$sql}) acts JOIN users u ON u.id = acts.user_id
             WHERE u.{$fk} IS NULL
             OR (u.{$fk} IS NOT NULL AND NOT EXISTS (
                 SELECT 1 FROM {$table} g WHERE g.id = u.{$fk}))",
            $bindings
        )->c;

        $unknownPrev = (int) DB::selectOne(
            "SELECT COUNT(DISTINCT acts.user_id) AS c
             FROM ({$prevSql}) acts JOIN users u ON u.id = acts.user_id
             WHERE u.{$fk} IS NULL
             OR (u.{$fk} IS NOT NULL AND NOT EXISTS (
                 SELECT 1 FROM {$table} g WHERE g.id = u.{$fk}))",
            $prevBindings
        )->c;

        if ($nullRegistered + $orphanRegistered > 0 || $unknownActive > 0) {
            $unknownRegistered = $nullRegistered + $orphanRegistered;
            $rows[] = [
                'id' => null,
                'name' => 'Unknown / Not Assigned',
                'registered_students' => $unknownRegistered,
                'active_students' => $unknownActive,
                'inactive_students' => max(0, $unknownRegistered - $unknownActive),
                'activity_rate' => $this->activityRate($unknownActive, $unknownRegistered),
                'total_activities' => 0, // detail rows counted per group above
                'previous_period_active_students' => $unknownPrev,
                'change_percentage' => $this->changePercentage($unknownActive, $unknownPrev),
            ];
        }

        return $rows;
    }

    /**
     * Department analytics table with search / sort / pagination — all
     * backend-side. Returns a paginator-compatible array.
     */
    public function departmentsTable(array $period, string $search = '', string $sort = 'active_students', string $direction = 'desc', int $page = 1, int $perPage = 15): array
    {
        return $this->paginate(
            $this->groupTable('departments', 'g.name', $period['start'], $period['end'], $period['prev_start'], $period['prev_end']),
            $search, $sort, $direction, $page, $perPage
        );
    }

    /**
     * University analytics table. Universities name students' institutions via
     * name_en (schema has name_en/name_am, no name column).
     */
    public function universitiesTable(array $period, string $search = '', string $sort = 'active_students', string $direction = 'desc', int $page = 1, int $perPage = 15): array
    {
        return $this->paginate(
            $this->groupTable('universities', "COALESCE(g.name_en, g.name_am, CONCAT('University #', g.id))", $period['start'], $period['end'], $period['prev_start'], $period['prev_end']),
            $search, $sort, $direction, $page, $perPage
        );
    }

    /** Backend-side search / sort / slice over aggregated rows. */
    private function paginate(array $rows, string $search, string $sort, string $direction, int $page, int $perPage): array
    {
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(mb_strtolower((string) $r['name']), $needle)));
        }

        $allowed = ['registered_students', 'active_students', 'inactive_students', 'activity_rate', 'total_activities', 'change_percentage', 'name'];
        if (! in_array($sort, $allowed, true)) {
            $sort = 'active_students';
        }
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        usort($rows, function ($a, $b) use ($sort, $direction) {
            $cmp = $sort === 'name'
                ? strcasecmp((string) $a['name'], (string) $b['name'])
                : $a[$sort] <=> $b[$sort];

            return $direction === 'asc' ? $cmp : -$cmp;
        });

        $total = count($rows);
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        // Rank is by active students (desc) regardless of table sorting.
        $ranked = $rows;
        usort($ranked, fn ($a, $b) => $b['active_students'] <=> $a['active_students']);
        $rankMap = [];
        foreach ($ranked as $i => $r) {
            $rankMap[$r['id'] ?? 'unknown'] = $i + 1;
        }
        foreach ($slice as &$row) {
            $row['rank'] = $rankMap[$row['id'] ?? 'unknown'] ?? null;
        }

        return [
            'data' => array_values($slice),
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
        ];
    }

    /**
     * Active-students-over-time buckets.
     * week → 7 day buckets (Mon..Sun), month → day buckets, year → month buckets,
     * custom → day buckets (auto-switches to month buckets beyond 1 year).
     */
    public function trend(array $period, array $filters = []): array
    {
        [$start, $end] = [$period['start'], $period['end']];
        [$universityId, $departmentId] = $this->dimensionFilters($filters);
        $spanDays = $start->diffInDays($end) + 1;

        $granularity = 'day';
        if ($period['type'] === 'this_year' || $period['type'] === 'last_year' || $spanDays > 366) {
            $granularity = 'month';
        }

        [$sql, $bindings] = $this->scopedActivitySql($start, $end, $universityId, $departmentId);

        $bucketExpr = $granularity === 'month'
            ? "DATE_FORMAT(acts.occurred_at, '%Y-%m')"
            : 'DATE(acts.occurred_at)';

        $rows = DB::select(
            "SELECT {$bucketExpr} AS bucket, COUNT(DISTINCT acts.user_id) AS active_students, COUNT(*) AS activities
             FROM ({$sql}) acts
             GROUP BY bucket
             ORDER BY bucket ASC",
            $bindings
        );

        $map = [];
        foreach ($rows as $r) {
            $map[$r->bucket] = $r;
        }

        // Fill every bucket in the range — zero-activity days stay visible.
        $buckets = [];
        if ($granularity === 'month') {
            $cursor = $start->startOfDay();
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->format('Y-m');
                $buckets[] = [
                    'date' => $key,
                    'active_students' => (int) ($map[$key]->active_students ?? 0),
                    'activities' => (int) ($map[$key]->activities ?? 0),
                ];
                $cursor = $cursor->addMonth()->startOfMonth();
            }
        } else {
            $cursor = $start->startOfDay();
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->toDateString();
                $buckets[] = [
                    'date' => $key,
                    'active_students' => (int) ($map[$key]->active_students ?? 0),
                    'activities' => (int) ($map[$key]->activities ?? 0),
                ];
                $cursor = $cursor->addDay();
            }
        }

        return [
            'granularity' => $granularity,
            'buckets' => $buckets,
        ];
    }

    /**
     * Feature engagement: unique students + activities per feature source,
     * with percentage of students active on each feature relative to overall
     * active students.
     */
    public function features(array $period, array $filters = []): array
    {
        [$start, $end] = [$period['start'], $period['end']];
        [$universityId, $departmentId] = $this->dimensionFilters($filters);

        $overallActive = $this->activeStudents($start, $end, $filters);

        $definitions = [
            'exams' => "SELECT user_id, COALESCE(completed_at, start_time, created_at) AS occurred_at
                        FROM exam_attempts WHERE deleted_at IS NULL AND start_time IS NOT NULL",
            'short_notes' => "SELECT user_id, MIN(created_at) AS occurred_at
                              FROM user_activity_logs
                              WHERE activity_type = 'short_note_view'
                              GROUP BY user_id, DATE(created_at), reference_id",
            'study_plans' => "SELECT student_id AS user_id, created_at AS occurred_at
                              FROM study_plans",
            'study_sessions' => "SELECT user_id, started_at AS occurred_at
                                 FROM study_sessions WHERE deleted_at IS NULL AND started_at IS NOT NULL",
            'quizzes' => "SELECT student_id AS user_id, created_at AS occurred_at
                          FROM study_quizzes",
        ];

        $studentScope = 'SELECT id FROM users WHERE role_id = (SELECT id FROM roles WHERE slug = ?) AND deleted_at IS NULL'
            .($universityId !== null ? ' AND university_id = '.(int) $universityId : '')
            .($departmentId !== null ? ' AND department_id = '.(int) $departmentId : '');

        $rows = [];
        foreach ($definitions as $feature => $sourceSql) {
            $count = (int) DB::selectOne(
                "SELECT COUNT(DISTINCT acts.user_id) AS c
                 FROM ({$sourceSql}) acts
                 WHERE acts.occurred_at BETWEEN ? AND ?
                 AND acts.user_id IN ({$studentScope})",
                [$start->toDateTimeString(), $end->toDateTimeString(), self::ROLE_SLUG_STUDENT]
            )->c;

            $acts = (int) DB::selectOne(
                "SELECT COUNT(*) AS c FROM ({$sourceSql}) s
                 WHERE s.occurred_at BETWEEN ? AND ?
                 AND s.user_id IN ({$studentScope})",
                [$start->toDateTimeString(), $end->toDateTimeString(), self::ROLE_SLUG_STUDENT]
            )->c;

            $rows[] = [
                'feature' => $feature,
                'unique_students' => $count,
                'activities' => $acts,
                'percentage' => $overallActive > 0 ? round(($count / $overallActive) * 100, 1) : 0.0,
            ];
        }

        usort($rows, fn ($a, $b) => $b['unique_students'] <=> $a['unique_students']);

        return $rows;
    }
}
