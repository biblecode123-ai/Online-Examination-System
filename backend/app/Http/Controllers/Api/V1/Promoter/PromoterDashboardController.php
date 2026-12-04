<?php

namespace App\Http\Controllers\Api\V1\Promoter;

use App\Http\Controllers\Controller;
use App\Services\PromoterDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @OA\Tag(
 *     name="Promoter Dashboard",
 *     description="Promoter-facing dashboard endpoints for monitoring referral performance"
 * )
 */
class PromoterDashboardController extends Controller
{
    public function __construct(
        private PromoterDashboardService $dashboardService
    ) {}

    /**
     * GET /promoter/dashboard/summary
     *
     * Return overview metrics: clicks, registrations, conversions, revenue, commissions.
     */
    public function summary(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getSummary(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/referrals
     *
     * Return referral analytics including funnel data and click/registration trends.
     */
    public function referralAnalytics(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getReferralAnalytics(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/users
     *
     * Paginated list of users acquired by the promoter with search & filter.
     */
    public function userList(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['q', 'subscription']);
            $page = (int) $request->get('page', 1);
            $perPage = min((int) $request->get('per_page', 20), 100);

            $result = $this->dashboardService->getUserList($filters, $page, $perPage);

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
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/revenue
     *
     * Return revenue and commission analytics.
     */
    public function revenue(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getRevenueAnalytics(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/commissions
     *
     * Paginated commission history with status/type filters.
     */
    public function commissionHistory(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['status', 'type', 'date_from', 'date_to']);
            $page = (int) $request->get('page', 1);
            $perPage = min((int) $request->get('per_page', 20), 100);

            $result = $this->dashboardService->getCommissionHistory($filters, $page, $perPage);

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
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/performance
     *
     * Marketing performance analytics: clicks, conversion, revenue per user, by source.
     */
    public function performance(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getMarketingPerformance(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /promoter/dashboard/all
     *
     * All dashboard metrics in a single call for the homepage.
     */
    public function allMetrics(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->dashboardService->getAllMetrics(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
