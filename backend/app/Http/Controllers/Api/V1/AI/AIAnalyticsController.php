<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\AI\AIUsageAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIAnalyticsController extends BaseController
{
    protected AIUsageAnalytics $analytics;

    public function __construct(AIUsageAnalytics $analytics)
    {
        $this->analytics = $analytics;
    }

    public function dashboard(Request $request): JsonResponse
    {
        try {
            $data = $this->analytics->dashboard($request->only(['date_from', 'date_to']));

            return $this->successResponse($data, 'Analytics retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load analytics', $e);
        }
    }

    public function logs(Request $request): JsonResponse
    {
        try {
            $logs = $this->analytics->getLogs(
                $request->only(['status', 'feature', 'provider_id', 'date_from', 'date_to']),
                (int) $request->input('per_page', 20)
            );

            return $this->paginatedResponse($logs, 'Request logs retrieved');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load request logs', $e);
        }
    }

    public function clearCache(): JsonResponse
    {
        try {
            \Illuminate\Support\Facades\Cache::flush();
            return $this->successResponse(null, 'AI response cache cleared successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to clear cache', $e);
        }
    }
}
