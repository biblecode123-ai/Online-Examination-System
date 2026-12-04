<?php

namespace App\Services;

use App\Models\FraudLog;
use App\Models\User;
use App\Models\UserActivitySession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Request;

class FraudDetectionService
{
    /**
     * Check if this is a self-referral attempt.
     */
    public function isSelfReferral(User $user, User $referrer): bool
    {
        // Same IP address
        $recentSessions = UserActivitySession::where('user_id', $referrer->id)
            ->where('start_time', '>=', now()->subHours(24))
            ->pluck('ip_address')
            ->unique();

        $currentIp = Request::ip();

        return $recentSessions->contains($currentIp);
    }

    /**
     * Check for duplicate IP activity.
     */
    public function checkDuplicateIp(User $user): bool
    {
        $currentIp = Request::ip();
        $cacheKey = "ip_activity:{$currentIp}";

        $count = Cache::get($cacheKey, 0);
        $count++;

        // Reset counter every hour
        Cache::put($cacheKey, $count, 3600);

        $maxActionsPerHour = (int) app(PointService::class)->getSetting('max_actions_per_hour', 100);

        if ($count > $maxActionsPerHour) {
            $this->logFraud($user, 'duplicate_ip', 'high', [
                'ip_address' => $currentIp,
                'action_count' => $count,
            ]);
            return true;
        }

        return false;
    }

    /**
     * Check for device fingerprint mismatch.
     */
    public function checkDeviceFingerprint(User $user): bool
    {
        $userAgent = Request::userAgent();
        $cacheKey = "user_device:{$user->id}";

        $lastUserAgent = Cache::get($cacheKey);

        if ($lastUserAgent && $lastUserAgent !== $userAgent) {
            // Log suspicious activity but don't block
            $this->logFraud($user, 'device_fingerprint_mismatch', 'low', [
                'previous_user_agent' => $lastUserAgent,
                'current_user_agent' => $userAgent,
            ]);
        }

        Cache::put($cacheKey, $userAgent, 86400); // 24 hours

        return false;
    }

    /**
     * Check for session inactivity (idle farming).
     */
    public function checkSessionInactivity(User $user): bool
    {
        $activeSession = app(ActivityTrackingService::class)->getActiveSession($user);

        if (!$activeSession) {
            return false;
        }

        $inactiveMinutes = $activeSession->start_time->diffInMinutes(now());
        $maxInactiveMinutes = (int) app(PointService::class)->getSetting('max_inactive_minutes', 30);

        if ($inactiveMinutes > $maxInactiveMinutes) {
            $this->logFraud($user, 'session_inactivity', 'medium', [
                'session_id' => $activeSession->id,
                'inactive_minutes' => $inactiveMinutes,
            ]);

            // End the inactive session
            app(ActivityTrackingService::class)->endSession($user, $activeSession);

            return true;
        }

        return false;
    }

    /**
     * Check for spam actions (too many actions in short time).
     */
    public function checkSpamAction(User $user, string $actionType): bool
    {
        $cacheKey = "spam_check:{$user->id}:{$actionType}";

        $count = Cache::get($cacheKey, 0);
        $count++;

        // Reset counter every minute
        Cache::put($cacheKey, $count, 60);

        $maxActionsPerMinute = (int) app(PointService::class)->getSetting('max_actions_per_minute', 10);

        if ($count > $maxActionsPerMinute) {
            $this->logFraud($user, 'spam_action', 'high', [
                'action_type' => $actionType,
                'action_count' => $count,
            ]);
            return true;
        }

        return false;
    }

    /**
     * Check for abnormal activity patterns.
     */
    public function checkAbnormalActivity(User $user): bool
    {
        // Check if user has too many points in short time
        $recentPoints = \App\Models\PointsLedger::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHours(1))
            ->sum('points');

        $maxPointsPerHour = (int) app(PointService::class)->getSetting('max_points_per_hour', 500);

        if ($recentPoints > $maxPointsPerHour) {
            $this->logFraud($user, 'abnormal_activity', 'critical', [
                'recent_points' => $recentPoints,
                'max_allowed' => $maxPointsPerHour,
            ]);

            // Deduct excess points
            $pointsToDeduct = $recentPoints - $maxPointsPerHour;
            app(PointService::class)->deductPoints(
                $user,
                $pointsToDeduct,
                'admin_adjustment',
                null,
                ['reason' => 'abnormal_activity_fraud_detection']
            );

            return true;
        }

        return false;
    }

    /**
     * Log fraud detection.
     */
    protected function logFraud(User $user, string $fraudType, string $severity, array $details): void
    {
        FraudLog::create([
            'user_id' => $user->id,
            'fraud_type' => $fraudType,
            'severity' => $severity,
            'details' => $details,
        ]);
    }

    /**
     * Get user's fraud score (0-100, higher = more suspicious).
     */
    public function getFraudScore(User $user): int
    {
        $fraudLogs = FraudLog::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        if ($fraudLogs->isEmpty()) {
            return 0;
        }

        $score = 0;
        foreach ($fraudLogs as $log) {
            switch ($log->severity) {
                case 'low':
                    $score += 5;
                    break;
                case 'medium':
                    $score += 15;
                    break;
                case 'high':
                    $score += 30;
                    break;
                case 'critical':
                    $score += 50;
                    break;
            }
        }

        return min($score, 100);
    }

    /**
     * Check if user should be blocked from earning points.
     */
    public function shouldBlockPoints(User $user): bool
    {
        $fraudScore = $this->getFraudScore($user);
        $blockThreshold = (int) app(PointService::class)->getSetting('fraud_block_threshold', 70);

        return $fraudScore >= $blockThreshold;
    }

    /**
     * Resolve a fraud log.
     */
    public function resolveFraudLog(int $fraudLogId): void
    {
        FraudLog::where('id', $fraudLogId)->update(['is_resolved' => true]);
    }
}
