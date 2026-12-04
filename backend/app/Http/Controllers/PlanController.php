<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlanController extends Controller
{
    /**
     * List all active plans (public).
     * GET /api/plans
     * 
     * Returns only Free and Premium plans as per business rule:
     * - Free Plan: 0 ETB/year
     * - Premium Plan: 200 ETB/year
     */
    public function index()
    {
        $plans = Plan::where('is_active', true)
            ->orderBy('price')
            ->get()
            ->map(function ($plan) {
                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'price' => (float) $plan->price,
                    'currency' => 'ETB',
                    'duration_days' => $plan->duration_days,
                    'billing_cycle' => 'yearly',
                    'is_premium' => $plan->price > 0,
                    'description' => $plan->description,
                    'is_active' => $plan->is_active,
                    'features' => $plan->feature_limits ?? [],
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $plans,
            'message' => null
        ]);
    }

    /**
     * List all plans (admin).
     * GET /api/admin/subscription-plans
     */
    public function adminIndex()
    {
        $plans = Plan::orderBy('price')->get()
            ->map(function ($plan) {
                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'price' => (float) $plan->price,
                    'currency' => 'ETB',
                    'duration_days' => $plan->duration_days,
                    'billing_cycle' => 'yearly',
                    'is_premium' => $plan->price > 0,
                    'description' => $plan->description,
                    'is_active' => $plan->is_active,
                    'features' => $plan->feature_limits ?? [],
                    'created_at' => $plan->created_at?->toISOString(),
                    'updated_at' => $plan->updated_at?->toISOString(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $plans,
            'message' => null
        ]);
    }

    /**
     * Create a new plan (admin).
     * POST /api/admin/subscription-plans
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_days' => 'required|integer|min:1',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $plan = Plan::create([
            'name' => $request->name,
            'price' => $request->price,
            'duration_days' => $request->duration_days,
            'description' => $request->description,
            'is_active' => $request->is_active ?? true,
        ]);

        return response()->json([
            'success' => true,
            'data' => $plan,
            'message' => 'Plan created successfully'
        ], 201);
    }

    /**
     * Update a plan (admin).
     * PUT /api/admin/subscription-plans/{id}
     */
    public function update(Request $request, $id)
    {
        $plan = Plan::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'price' => 'sometimes|required|numeric|min:0',
            'duration_days' => 'sometimes|required|integer|min:1',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $plan->update($validator->validated());

        return response()->json([
            'success' => true,
            'data' => $plan,
            'message' => 'Plan updated successfully'
        ]);
    }

    /**
     * Delete a plan (admin).
     * DELETE /api/admin/subscription-plans/{id}
     */
    public function destroy($id)
    {
        $plan = Plan::findOrFail($id);
        $plan->delete();

        return response()->json([
            'success' => true,
            'message' => 'Plan deleted successfully'
        ]);
    }
}
