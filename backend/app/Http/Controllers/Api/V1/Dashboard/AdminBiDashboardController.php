<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AdminBiDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminBiDashboardController extends Controller
{
    public function __construct(
        private AdminBiDashboardService $dashboardService
    ) {}

    /**
     * GET /admin/bi/dashboard/summary
     */
    public function summary(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getSummary(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Dashboard summary error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to load dashboard summary'], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/top-exams
     */
    public function topExams(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getTopExams(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Top exams error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/top-categories
     */
    public function topCategories(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getTopExamCategories(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Top categories error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/top-departments
     */
    public function topDepartments(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getTopDepartments(),
            ]);
        } catch (\Exception $e) {
            error_log('BI Top departments error: ' . $e->getMessage());
            \Illuminate\Support\Facades\Log::error('BI Top departments error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/users/distribution
     */
    public function userDistribution(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getUserDistribution(),
            ]);
        } catch (\Exception $e) {
            error_log('BI User distribution error: ' . $e->getMessage());
            \Illuminate\Support\Facades\Log::error('BI User distribution error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/users/growth
     * Dedicated lightweight endpoint for user growth data.
     * Returns monthly registration counts for the last 24 months via single SQL GROUP BY.
     */
    public function userGrowth(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getUserGrowth(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI User growth error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/users/universities
     */
    public function universityStatistics(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getUniversityStatistics(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI University stats error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/revenue
     */
    public function revenue(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getRevenueAnalytics(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Revenue error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/marketing
     */
    public function marketing(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getMarketingAnalytics(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Marketing error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/users/directory
     */
    public function userDirectory(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['q', 'university_id', 'university', 'department_id', 'date_from', 'date_to', 'subscription', 'registration_source']);
            $page = (int) $request->get('page', 1);
            $perPage = (int) $request->get('per_page', 20);

            $result = $this->dashboardService->getUserDirectory($filters, $page, $perPage);

            // current_page + data at top level so fetchApi passes through full paginated object
            return response()->json([
                'success' => true,
                'data' => $result['data'],
                'current_page' => $result['current_page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'last_page' => $result['last_page'],
                'meta' => $result['meta'],
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI User directory error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => [], 'meta' => ['total' => 0, 'last_page' => 1, 'current_page' => 1, 'per_page' => 20]], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/marketing/student-list
     * Returns a downloadable student list for marketing campaigns.
     */
    public function marketingStudentList(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['university_id', 'department_id', 'subscription']);
            $result = $this->dashboardService->getMarketingStudentList($filters);

            return response()->json([
                'success' => true,
                'data' => $result['data'],
                'total' => $result['total'],
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI Marketing student list error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => [], 'total' => 0], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/exam-analytics
     * Optional: date_from, date_to (Y-m-d), limit (default 50).
     */
    public function examAnalytics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->windowRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $data = $this->dashboardService->getExamAnalytics(
                $request->get('date_from'),
                $request->get('date_to'),
                max(1, min(200, (int) $request->get('limit', 50))),
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI exam analytics error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/category-analytics
     * Optional: date_from, date_to (Y-m-d).
     */
    public function categoryAnalytics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->windowRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $data = $this->dashboardService->getCategoryAnalytics(
                $request->get('date_from'),
                $request->get('date_to'),
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI category analytics error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/retakes
     * Optional: date_from, date_to (Y-m-d).
     */
    public function retakes(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->windowRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $data = $this->dashboardService->getRetakeAnalytics(
                $request->get('date_from'),
                $request->get('date_to'),
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI retakes error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * GET /admin/bi/dashboard/mode-analytics
     * Optional: date_from, date_to (Y-m-d).
     */
    public function modeAnalytics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->windowRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $data = $this->dashboardService->getModeAnalytics(
                $request->get('date_from'),
                $request->get('date_to'),
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI mode analytics error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /**
     * Shared validation for the Phase 2 windowed endpoints.
     */
    private function windowRules(int $maxLimit = 200): array
    {
        return [
            'date_from' => ['nullable', 'date', 'before_or_equal:today'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from', 'before_or_equal:today'],
            'limit' => ['nullable', 'integer', 'min:1', "max:$maxLimit"],
        ];
    }


    /**
     * GET /admin/bi/dashboard/department-analytics
     * Optional: date_from, date_to (Y-m-d), limit (1-200).
     */
    public function departmentAnalytics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->windowRules(maxLimit: 200));

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $data = $this->dashboardService->getDepartmentAnalytics(
                $request->get('date_from'),
                $request->get('date_to'),
                max(1, min(200, (int) $request->get('limit', 50))),
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI department analytics error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }
    /**
     * GET /admin/bi/dashboard/all
     * Returns all metrics in a single call for the main dashboard page.
     */
    public function allMetrics(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getAllMetrics(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('BI All metrics error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }
}
