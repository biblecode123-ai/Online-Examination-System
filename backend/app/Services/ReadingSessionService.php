<?php

namespace App\Services;

use App\Models\ReadingSession;
use App\Models\UserDailyAnalytics;
use App\Models\StudyMaterial;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ReadingSessionService
{
    private const HEARTBEAT_INTERVAL = 30; // seconds
    private const MAX_CREDIT_PER_HEARTBEAT = 60; // seconds
    private const INACTIVITY_THRESHOLD = 120; // seconds (2 minutes)
    private const EXPIRATION_THRESHOLD = 120; // seconds (2 minutes)

    public function startSession(int $studyMaterialId): ReadingSession
    {
        $user = Auth::user();
        
        // Find existing non-terminal session
        $session = ReadingSession::where('user_id', $user->id)
            ->where('study_material_id', $studyMaterialId)
            ->whereNotIn('status', ['completed', 'expired'])
            ->first();

        if ($session) {
            return $session;
        }

        $session = ReadingSession::create([
            'user_id' => $user->id,
            'study_material_id' => $studyMaterialId,
            'status' => 'active',
            'started_at' => now(),
            'last_activity_at' => now(),
            'active_seconds' => 0,
        ]);

        UserDailyAnalytics::recordStudyActivity($user->id, 0, started: true);

        return $session;
    }

    public function heartbeat(int $sessionId, int $elapsedSeconds): ReadingSession
    {
        $session = ReadingSession::findOrFail($sessionId);

        if (in_array($session->status, ['completed', 'expired'])) {
            throw new \Exception('Cannot update terminal session.');
        }

        // Validate timing: Prevent excessive crediting and impossible intervals
        $actualElapsed = min($elapsedSeconds, self::MAX_CREDIT_PER_HEARTBEAT);
        
        $session->active_seconds += $actualElapsed;
        $session->last_activity_at = now();
        $session->status = 'active';
        $session->save();

        UserDailyAnalytics::recordStudyActivity($session->user_id, $actualElapsed);

        return $session;
    }

    public function endSession(int $sessionId, int $progressPercent): ReadingSession
    {
        $session = ReadingSession::findOrFail($sessionId);

        if (in_array($session->status, ['completed', 'expired'])) {
            return $session;
        }

        $session->ended_at = now();
        $session->status = 'completed';
        $session->progress_percent = $progressPercent;
        $session->save();

        UserDailyAnalytics::recordStudyActivity($session->user_id, 0, completed: true);

        return $session;
    }

    public function expireIdleSessions(): void
    {
        ReadingSession::where('status', 'active')
            ->where('last_activity_at', '<', now()->subSeconds(self::EXPIRATION_THRESHOLD))
            ->update(['status' => 'expired', 'ended_at' => now()]);
    }
}
