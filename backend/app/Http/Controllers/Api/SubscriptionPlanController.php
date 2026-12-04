<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionPlanController extends Controller
{
    /**
     * Get all active subscription plans.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $plans = Plan::where('is_active', true)
            ->orderBy('duration_days')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => PlanResource::collection($plans->items()),
            'meta' => [
                'pagination' => [
                    'current_page' => $plans->currentPage(),
                    'per_page' => $plans->perPage(),
                    'total' => $plans->total(),
                    'total_pages' => $plans->lastPage(),
                ],
            ],
        ]);
    }
}
