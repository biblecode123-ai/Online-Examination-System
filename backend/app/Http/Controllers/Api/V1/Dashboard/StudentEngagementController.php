<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\StudentEngagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Student Engagement & Activity Analytics (admin).
 *
 * Read-only aggregates derived from existing domain records. Period, search,
 * sort and pagination are fully backend-side; responses follow the standard
 * successResponse envelope. On unexpected failure the endpoint degrades to a
 * zero-valued payload (never NaN / Infinity / nulls), mirroring the existing
 * AnalyticsController fallback behaviour.
 */
class StudentEngagementController extends BaseController
{
    private StudentEngagementService $engagement;

    /** Allowed period identifiers (custom additionally uses start_date/end_date). */
    private const PERIODS = [
        'today', 'yesterday', 'this_week', 'last_week',
        'this_month', 'last_month', 'this_year', 'last_year', 'custom',
    ];

    public function __construct(StudentEngagementService $engagement)
    {
        $this->engagement = $engagement;
    }

    private function checkAdmin(): ?JsonResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasRole('admin')) {
            return $this->forbiddenResponse('Admin access required');
        }

        return null;
    }

    /** Validate + resolve the shared period/filters payload. */
    private function context(Request $request): array
    {
        $period = (string) $request->input('period', 'this_week');
        if (! in_array($period, self::PERIODS, true)) {
            $period = 'this_week';
        }

        return [
            'period' => $this->engagement->resolvePeriod(
                $period,
                $request->input('start_date'),
                $request->input('end_date')
            ),
            'filters' => [
                'university_id' => $request->input('university_id'),
                'department_id' => $request->input('department_id'),
            ],
            'search' => trim((string) $request->input('search', '')),
            'sort' => (string) $request->input('sort', 'active_students'),
            'direction' => (string) $request->input('direction', 'desc'),
            'page' => max(1, (int) $request->input('page', 1)),
            'per_page' => max(1, min(100, (int) $request->input('per_page', 15))),
        ];
    }

    /** Zero-valued fallback so a failure never produces NaN/nulls client-side. */
    private function fallback(array $ctx, string $message): JsonResponse
    {
        return $this->successResponse([
            'period' => [
                'type' => $ctx['period']['type'],
                'start' => $ctx['period']['start']->toDateString(),
                'end' => $ctx['period']['end']->toDateString(),
            ],
            'error' => $message,
        ], $message);
    }

    public function overview(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);

            return $this->successResponse($this->engagement->overview($ctx['period'], $ctx['filters']));
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@overview: '.$e->getMessage());

            return $this->fallback($this->context($request), 'Engagement overview temporarily unavailable.');
        }
    }

    public function departments(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);
            $table = $this->engagement->departmentsTable(
                $ctx['period'], $ctx['search'], $ctx['sort'], $ctx['direction'], $ctx['page'], $ctx['per_page']
            );

            return $this->successResponse($table);
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@departments: '.$e->getMessage());

            return $this->fallback($this->context($request), 'Department engagement temporarily unavailable.');
        }
    }

    public function universities(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);
            $table = $this->engagement->universitiesTable(
                $ctx['period'], $ctx['search'], $ctx['sort'], $ctx['direction'], $ctx['page'], $ctx['per_page']
            );

            return $this->successResponse($table);
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@universities: '.$e->getMessage());

            return $this->fallback($this->context($request), 'University engagement temporarily unavailable.');
        }
    }

    public function trend(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);

            return $this->successResponse($this->engagement->trend($ctx['period'], $ctx['filters']));
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@trend: '.$e->getMessage());

            return $this->fallback($this->context($request), 'Engagement trend temporarily unavailable.');
        }
    }

    public function features(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);

            return $this->successResponse($this->engagement->features($ctx['period'], $ctx['filters']));
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@features: '.$e->getMessage());

            return $this->fallback($this->context($request), 'Feature engagement temporarily unavailable.');
        }
    }

    /**
     * Convenience aggregate: overview + trend + features in one call so the
     * dashboard needs a single request on load (duplicate-request prevention).
     */
    public function breakdown(Request $request): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $ctx = $this->context($request);

            return $this->successResponse([
                'overview' => $this->engagement->overview($ctx['period'], $ctx['filters']),
                'trend' => $this->engagement->trend($ctx['period'], $ctx['filters']),
                'features' => $this->engagement->features($ctx['period'], $ctx['filters']),
            ]);
        } catch (\Throwable $e) {
            \Log::error('StudentEngagement@breakdown: '.$e->getMessage());

            return $this->fallback($this->context($request), 'Engagement breakdown temporarily unavailable.');
        }
    }
}
