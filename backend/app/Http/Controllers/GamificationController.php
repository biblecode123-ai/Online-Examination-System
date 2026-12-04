<?php

namespace App\Http\Controllers;

use App\Services\ActivityTrackingService;
use App\Services\FraudDetectionService;
use App\Services\PointService;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GamificationController extends Controller
{
    protected PointService $pointService;
    protected ReferralService $referralService;
    protected ActivityTrackingService $activityService;
    protected FraudDetectionService $fraudService;

    public function __construct(
        PointService $pointService,
        ReferralService $referralService,
        ActivityTrackingService $activityService,
        FraudDetectionService $fraudService
    ) {
        $this->pointService = $pointService;
        $this->referralService = $referralService;
        $this->activityService = $activityService;
        $this->fraudService = $fraudService;
    }

    /**
     * Get user's referral information.
     */
    public function getReferralInfo()
    {
        $user = Auth::user();
        
        return response()->json([
            'success' => true,
            'data' => $this->referralService->getReferralStats($user),
        ]);
    }

    /**
     * Register with referral code.
     */
    public function registerWithReferral(Request $request)
    {
        $request->validate([
            'referral_code' => 'required|string|max:20',
        ]);

        $user = Auth::user();
        $success = $this->referralService->processReferral($user, $request->referral_code);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Referral processed successfully' : 'Invalid referral code or already used',
        ]);
    }

    /**
     * Get user's points balance.
     */
    public function getPointsBalance()
    {
        $user = Auth::user();
        $points = $this->pointService->getUserPoints($user);

        return response()->json([
            'success' => true,
            'data' => [
                'total_points' => $points,
                'user_id' => $user->id,
            ],
        ]);
    }

    /**
     * Get user's points history.
     */
    public function getPointsHistory(Request $request)
    {
        $request->validate([
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $user = Auth::user();
        $limit = $request->input('limit', 50);
        $history = $this->pointService->getPointsHistory($user, $limit);

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    /**
     * Start activity session.
     */
    public function startActivitySession()
    {
        $user = Auth::user();

        // Check for fraud
        if ($this->fraudService->shouldBlockPoints($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Account temporarily restricted due to suspicious activity',
            ], 403);
        }

        $session = $this->activityService->startSession($user);

        return response()->json([
            'success' => true,
            'data' => [
                'session_id' => $session->id,
                'start_time' => $session->start_time,
            ],
        ]);
    }

    /**
     * End activity session.
     */
    public function endActivitySession(Request $request)
    {
        $request->validate([
            'session_id' => 'nullable|integer|exists:user_activity_sessions,id',
        ]);

        $user = Auth::user();
        $session = $request->input('session_id') ? 
            \App\Models\UserActivitySession::find($request->session_id) : null;

        $session = $this->activityService->endSession($user, $session);

        return response()->json([
            'success' => true,
            'data' => $session ? [
                'session_id' => $session->id,
                'duration_minutes' => $session->duration_minutes,
                'points_awarded' => $session->meta['points_awarded'] ?? 0,
            ] : null,
        ]);
    }

    /**
     * Get user's activity statistics.
     */
    public function getActivityStats(Request $request)
    {
        $request->validate([
            'days' => 'nullable|integer|min:1|max:365',
        ]);

        $user = Auth::user();
        $days = $request->input('days', 30);
        $stats = $this->activityService->getActivityStats($user, $days);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Track social action (like, share, comment).
     */
    public function trackSocialAction(Request $request)
    {
        $request->validate([
            'action_type' => 'required|string|in:like,share,comment,follow',
            'source_id' => 'nullable|integer',
        ]);

        $user = Auth::user();

        // Check for fraud
        if ($this->fraudService->checkSpamAction($user, $request->action_type)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many actions. Please wait before trying again.',
            ], 429);
        }

        $points = $this->pointService->awardPoints(
            $user,
            'social_action',
            $request->input('source_id'),
            [
                'action_type' => $request->action_type,
                'source_id' => $request->input('source_id'),
            ]
        );

        return response()->json([
            'success' => true,
            'data' => [
                'points_awarded' => $points,
                'action_type' => $request->action_type,
            ],
        ]);
    }

    /**
     * Get user's fraud score.
     */
    public function getFraudScore()
    {
        $user = Auth::user();
        $score = $this->fraudService->getFraudScore($user);

        return response()->json([
            'success' => true,
            'data' => [
                'fraud_score' => $score,
                'is_restricted' => $this->fraudService->shouldBlockPoints($user),
            ],
        ]);
    }
}
