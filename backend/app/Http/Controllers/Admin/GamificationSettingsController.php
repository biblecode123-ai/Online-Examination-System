<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PointsSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GamificationSettingsController extends Controller
{
    /**
     * Get all points settings.
     */
    public function index()
    {
        $settings = PointsSetting::all()->groupBy('group');

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    /**
     * Get settings by group.
     */
    public function getByGroup(Request $request)
    {
        $request->validate([
            'group' => 'required|string|in:referral,learning,social,session,limits,premium',
        ]);

        $settings = PointsSetting::byGroup($request->group)->active()->get();

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    /**
     * Update a points setting.
     */
    public function update(Request $request)
    {
        $request->validate([
            'key' => 'required|string|exists:points_settings,key',
            'value' => 'required',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $setting = PointsSetting::where('key', $request->key)->first();

        $setting->update([
            'value' => is_array($request->value) ? json_encode($request->value) : $request->value,
            'description' => $request->input('description', $setting->description),
            'is_active' => $request->input('is_active', $setting->is_active),
            'updated_by' => Auth::id(),
        ]);

        // Clear cache
        app(\App\Services\PointService::class)->clearSettingsCache();

        return response()->json([
            'success' => true,
            'data' => $setting,
            'message' => 'Setting updated successfully',
        ]);
    }

    /**
     * Create a new points setting.
     */
    public function store(Request $request)
    {
        $request->validate([
            'key' => 'required|string|unique:points_settings,key',
            'value' => 'required',
            'group' => 'required|string|in:referral,learning,social,session,limits,premium',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $setting = PointsSetting::create([
            'key' => $request->key,
            'value' => is_array($request->value) ? json_encode($request->value) : $request->value,
            'group' => $request->group,
            'description' => $request->input('description'),
            'is_active' => $request->input('is_active', true),
            'updated_by' => Auth::id(),
        ]);

        // Clear cache
        app(\App\Services\PointService::class)->clearSettingsCache();

        return response()->json([
            'success' => true,
            'data' => $setting,
            'message' => 'Setting created successfully',
        ]);
    }

    /**
     * Delete a points setting.
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'key' => 'required|string|exists:points_settings,key',
        ]);

        $setting = PointsSetting::where('key', $request->key)->first();
        $setting->delete();

        // Clear cache
        app(\App\Services\PointService::class)->clearSettingsCache();

        return response()->json([
            'success' => true,
            'message' => 'Setting deleted successfully',
        ]);
    }

    /**
     * Adjust user points manually (admin action).
     */
    public function adjustUserPoints(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'points' => 'required|integer',
            'reason' => 'required|string',
        ]);

        $user = \App\Models\User::findOrFail($request->user_id);
        $points = $request->points;
        $reason = $request->reason;

        try {
            if ($points > 0) {
                $awarded = app(\App\Services\PointService::class)->awardPoints(
                    $user,
                    'admin_adjustment',
                    null,
                    ['reason' => $reason, 'admin_id' => Auth::id()]
                );
            } else {
                $deducted = app(\App\Services\PointService::class)->deductPoints(
                    $user,
                    abs($points),
                    'admin_adjustment',
                    null,
                    ['reason' => $reason, 'admin_id' => Auth::id()]
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Points adjusted successfully',
                'data' => [
                    'user_id' => $user->id,
                    'points_adjusted' => $points,
                    'new_balance' => app(\App\Services\PointService::class)->getUserPoints($user),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Award premium to user (admin action).
     */
    public function awardPremium(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'reward_type' => 'required|string|in:premium_7_days,premium_30_days,premium_90_days',
        ]);

        $user = \App\Models\User::findOrFail($request->user_id);
        $reward = app(\App\Services\PremiumService::class)->awardPremium(
            $user,
            $request->reward_type,
            'admin_award'
        );

        return response()->json([
            'success' => true,
            'data' => $reward,
            'message' => 'Premium awarded successfully',
        ]);
    }

    /**
     * Revoke premium reward (admin action).
     */
    public function revokePremium(Request $request)
    {
        $request->validate([
            'reward_id' => 'required|integer|exists:user_rewards,id',
        ]);

        app(\App\Services\PremiumService::class)->revokePremium($request->reward_id);

        return response()->json([
            'success' => true,
            'message' => 'Premium revoked successfully',
        ]);
    }

    /**
     * Get fraud logs.
     */
    public function getFraudLogs(Request $request)
    {
        $request->validate([
            'severity' => 'nullable|string|in:low,medium,high,critical',
            'is_resolved' => 'nullable|boolean',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $query = \App\Models\FraudLog::with('user:id,name,email');

        if ($request->has('severity')) {
            $query->bySeverity($request->severity);
        }

        if ($request->has('is_resolved')) {
            if ($request->is_resolved) {
                $query->where('is_resolved', true);
            } else {
                $query->unresolved();
            }
        }

        $logs = $query->orderByDesc('created_at')
            ->limit($request->input('limit', 50))
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs,
        ]);
    }

    /**
     * Resolve fraud log.
     */
    public function resolveFraudLog(Request $request)
    {
        $request->validate([
            'fraud_log_id' => 'required|integer|exists:fraud_logs,id',
        ]);

        app(\App\Services\FraudDetectionService::class)->resolveFraudLog($request->fraud_log_id);

        return response()->json([
            'success' => true,
            'message' => 'Fraud log resolved successfully',
        ]);
    }
}
