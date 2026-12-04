<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivitySession;
use Illuminate\Support\Facades\Request;

class ActivityTrackingService
{
    protected PointService $pointService;

    public function __construct(PointService $pointService)
    {
        $this->pointService = $pointService;
    }

    /**
     * Start a new activity session.
     */
    public function startSession(User $user): UserActivitySession
    {
        // End any existing active sessions
        $this->endActiveSession($user);

        $session = UserActivitySession::create([
            'user_id' => $user->id,
            'start_time' => now(),
            'device_info' => $this->getDeviceInfo(),
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);

        return $session;
    }

    /**
     * End an active session.
     */
    public function endSession(User $user, ?UserActivitySession $session = null): ?UserActivitySession
    {
        if (!$session) {
            $session = $this->getActiveSession($user);
        }

        if (!$session) {
            return null;
        }

        $endTime = now();
        $duration = $session->start_time->diffInMinutes($endTime);

        // Only award points for sessions longer than minimum threshold
        $minSessionMinutes = (int) $this->pointService->getSetting('min_session_minutes', 5);
        
        if ($duration >= $minSessionMinutes) {
            // Award points for session time
            $pointsPerMinute = (int) $this->pointService->getSetting('points_per_session_minute', 1);
            $pointsToAward = min($duration, $pointsPerMinute);

            $this->pointService->awardPoints(
                $user,
                'session_time',
                $session->id,
                [
                    'duration_minutes' => $duration,
                    'points_awarded' => $pointsToAward,
                ]
            );
        }

        $session->update([
            'end_time' => $endTime,
            'duration_minutes' => $duration,
        ]);

        return $session;
    }

    /**
     * Get user's active session.
     */
    public function getActiveSession(User $user): ?UserActivitySession
    {
        return UserActivitySession::where('user_id', $user->id)
            ->active()
            ->first();
    }

    /**
     * End all active sessions for a user.
     */
    protected function endActiveSession(User $user): void
    {
        $activeSession = $this->getActiveSession($user);
        if ($activeSession) {
            $this->endSession($user, $activeSession);
        }
    }

    /**
     * Get device information.
     */
    protected function getDeviceInfo(): array
    {
        $userAgent = Request::userAgent();
        
        return [
            'user_agent' => $userAgent,
            'platform' => $this->detectPlatform($userAgent),
            'browser' => $this->detectBrowser($userAgent),
            'mobile' => $this->isMobile($userAgent),
        ];
    }

    /**
     * Detect platform from user agent.
     */
    protected function detectPlatform(string $userAgent): string
    {
        if (preg_match('/windows/i', $userAgent)) return 'Windows';
        if (preg_match('/macintosh|mac os x/i', $userAgent)) return 'Mac';
        if (preg_match('/linux/i', $userAgent)) return 'Linux';
        if (preg_match('/android/i', $userAgent)) return 'Android';
        if (preg_match('/iphone|ipad|ipod/i', $userAgent)) return 'iOS';
        
        return 'Unknown';
    }

    /**
     * Detect browser from user agent.
     */
    protected function detectBrowser(string $userAgent): string
    {
        if (preg_match('/chrome/i', $userAgent) && !preg_match('/edge/i', $userAgent)) return 'Chrome';
        if (preg_match('/safari/i', $userAgent) && !preg_match('/chrome/i', $userAgent)) return 'Safari';
        if (preg_match('/firefox/i', $userAgent)) return 'Firefox';
        if (preg_match('/edge/i', $userAgent)) return 'Edge';
        if (preg_match('/opera/i', $userAgent)) return 'Opera';
        
        return 'Unknown';
    }

    /**
     * Check if device is mobile.
     */
    protected function isMobile(string $userAgent): bool
    {
        return preg_match('/mobile|android|iphone|ipad|ipod/i', $userAgent);
    }

    /**
     * Get user's total activity time today.
     */
    public function getTodayActivityTime(User $user): int
    {
        return UserActivitySession::where('user_id', $user->id)
            ->whereDate('start_time', today())
            ->sum('duration_minutes');
    }

    /**
     * Get user's activity statistics.
     */
    public function getActivityStats(User $user, int $days = 30): array
    {
        $startDate = now()->subDays($days);

        $sessions = UserActivitySession::where('user_id', $user->id)
            ->where('start_time', '>=', $startDate)
            ->get();

        return [
            'total_sessions' => $sessions->count(),
            'total_minutes' => $sessions->sum('duration_minutes'),
            'average_session_duration' => $sessions->avg('duration_minutes') ?? 0,
            'longest_session' => $sessions->max('duration_minutes') ?? 0,
        ];
    }
}
