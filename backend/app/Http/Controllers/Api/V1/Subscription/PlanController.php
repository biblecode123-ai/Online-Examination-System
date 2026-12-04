<?php

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlanController extends BaseController
{
    /**
     * GET /api/v1/plans
     * Public: returns all active plans (both free and paid).
     */
    public function index(Request $request)
    {
        $plans = Plan::where('is_active', true)
            ->orderByRaw('price DESC')
            ->get();

        return $this->successResponse($plans);
    }

    /**
     * GET /api/v1/admin/subscription-plans
     * Admin: returns ALL plans (including inactive), same format as index().
     * This is the single source of truth for plan listing on both
     * the student subscription page and the admin settings page.
     */
    public function adminIndex(Request $request)
    {
        $plans = Plan::orderBy('created_at', 'desc')->get();

        return $this->successResponse($plans);
    }

    /**
     * POST /api/v1/admin/subscription-plans
     * Admin: create a new plan.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'             => 'required|string|max:255',
            'price'            => 'required|numeric|min:0',
            'duration_days'    => 'nullable|integer|min:1',
            'description'      => 'nullable|string|max:2000',
            'feature_limits'   => 'nullable|array',
            'is_active'        => 'boolean',
            'has_unlimited_access' => 'boolean',
            'trial_type'       => 'nullable|string|in:time,feature',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $plan = Plan::create($request->all());

        return $this->createdResponse($plan, 'Plan created successfully.');
    }

    /**
     * PUT /api/v1/admin/subscription-plans/{id}
     * Admin: update an existing plan.
     */
    public function update(Request $request, int $id)
    {
        $plan = Plan::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name'             => 'sometimes|required|string|max:255',
            'price'            => 'sometimes|required|numeric|min:0',
            'duration_days'    => 'nullable|integer|min:1',
            'description'      => 'nullable|string|max:2000',
            'feature_limits'   => 'nullable|array',
            'is_active'        => 'boolean',
            'has_unlimited_access' => 'boolean',
            'trial_type'       => 'nullable|string|in:time,feature',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $plan->update($request->all());
        $plan->refresh();

        return $this->successResponse($plan, 'Plan updated successfully.');
    }

    /**
     * DELETE /api/v1/admin/subscription-plans/{id}
     * Admin: delete a plan.
     */
    public function destroy(int $id)
    {
        $plan = Plan::findOrFail($id);

        // Soft-delete: just deactivate rather than hard-delete
        $plan->update(['is_active' => false]);

        return $this->successResponse(null, 'Plan deactivated successfully.');
    }
}
