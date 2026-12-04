<?php

namespace App\Services;

use App\Models\StudySession;
use App\Models\StudyMaterial;
use App\Models\StudyPlanTask;
use App\Models\StudyTaskCompletionRequirement;
use Carbon\Carbon;

class StudySessionTrackingService
{
    /**
     * Start a new study session.
     *
     * @param int $userId
     * @param string $sessionType
     * @param array $data
     * @return StudySession
     */
    public function startSession(int $userId, string $sessionType, array $data = []): StudySession
    {
        // Prevent duplicate active sessions for the same user + material
        $materialId = $data['study_material_id'] ?? null;
        if ($materialId && $sessionType === 'note_viewed') {
            $existing = StudySession::where('user_id', $userId)
                ->where('study_material_id', $materialId)
                ->whereIn('status', [StudySession::STATUS_ACTIVE, StudySession::STATUS_PAUSED])
                ->latest()
                ->first();

            if ($existing) {
                // Resume the existing session
                $existing->update([
                    'status' => StudySession::STATUS_ACTIVE,
                    'last_activity_at' => now(),
                ]);
                return $existing;
            }
        }

        return StudySession::create([
            'user_id' => $userId,
            'study_plan_task_id' => $data['study_plan_task_id'] ?? null,
            'study_material_id' => $materialId,
            'session_type' => $sessionType,
            'status' => StudySession::STATUS_ACTIVE,
            'started_at' => now(),
            'last_activity_at' => now(),
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * End a study session.
     *
     * @param StudySession $session
     * @param array $data
     * @return StudySession
     */
    public function endSession(StudySession $session, array $data = []): StudySession
    {
        if ($session->isTerminal()) {
            return $session;
        }

        $endedAt = $data['ended_at'] ?? now();
        $durationSeconds = $session->started_at ? $session->started_at->diffInSeconds($endedAt) : 0;
        
        $session->update([
            'status' => StudySession::STATUS_COMPLETED,
            'ended_at' => $endedAt,
            'duration_seconds' => $durationSeconds,
            'completion_percentage' => $data['completion_percentage'] ?? 0,
            'progress_percent' => $data['progress_percent'] ?? $data['completion_percentage'] ?? 0,
        ]);

        // Update material total study time if applicable
        if ($session->study_material_id) {
            $material = StudyMaterial::find($session->study_material_id);
            if ($material) {
                $material->increment('total_study_time', $session->active_seconds);
            }
        }

        return $session;
    }

    /**
     * Process a heartbeat from the frontend.
     *
     * Validates timing, credits active time (max 60s per heartbeat),
     * and prevents replay/double-count attacks.
     */
    public function heartbeat(StudySession $session): StudySession
    {
        if (!$session->canHeartbeat()) {
            return $session;
        }

        $now = now();
        $lastActivity = $session->last_activity_at ?? $session->started_at;

        if (!$lastActivity) {
            return $session;
        }

        $elapsed = $lastActivity->diffInSeconds($now);

        // Reject heartbeats too close together (< 15 seconds)
        if ($elapsed < 15) {
            return $session;
        }

        // Credit time: min(elapsed, 60) — never more than 60s per heartbeat
        $credit = min($elapsed, 60);

        // Reject future timestamps or impossibly long gaps (> 5 minutes)
        if ($elapsed > 300 || $now->isBefore($session->started_at)) {
            // Mark as expired — suspicious activity
            $session->update([
                'status' => StudySession::STATUS_EXPIRED,
                'ended_at' => $now,
            ]);
            return $session;
        }

        $session->update([
            'status' => StudySession::STATUS_ACTIVE,
            'last_activity_at' => $now,
            'active_seconds' => $session->active_seconds + $credit,
        ]);

        return $session;
    }

    /**
     * Pause a session (tab hidden / inactivity).
     */
    public function pauseSession(StudySession $session): StudySession
    {
        if ($session->status !== StudySession::STATUS_ACTIVE) {
            return $session;
        }

        $now = now();
        $lastActivity = $session->last_activity_at ?? $session->started_at;
        $credit = $lastActivity ? min($lastActivity->diffInSeconds($now), 60) : 0;

        $session->update([
            'status' => StudySession::STATUS_PAUSED,
            'last_activity_at' => $now,
            'active_seconds' => $session->active_seconds + max(0, $credit),
        ]);

        return $session;
    }

    /**
     * Expire sessions that have been inactive for more than 2 minutes.
     * Called by an artisan command on a schedule.
     */
    public function expireStaleSessions(): int
    {
        $cutoff = now()->subMinutes(2);

        return StudySession::whereIn('status', [StudySession::STATUS_ACTIVE, StudySession::STATUS_PAUSED])
            ->where('last_activity_at', '<', $cutoff)
            ->update([
                'status' => StudySession::STATUS_EXPIRED,
                'ended_at' => now(),
            ]);
    }

    /**
     * Update reading progress for a session.
     */
    public function updateProgress(StudySession $session, int $percent): StudySession
    {
        $session->update([
            'progress_percent' => max(0, min(100, $percent)),
            'completion_percentage' => max(0, min(100, $percent)),
        ]);

        return $session;
    }

    /**
     * Track a material view.
     *
     * @param int $userId
     * @param int $materialId
     * @param array $data
     * @return StudySession
     */
    public function trackMaterialView(int $userId, int $materialId, array $data = []): StudySession
    {
        $session = $this->startSession($userId, 'note_viewed', [
            'study_material_id' => $materialId,
            'study_plan_task_id' => $data['study_plan_task_id'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);

        // Update material view count
        $material = StudyMaterial::find($materialId);
        if ($material) {
            $material->increment('view_count');
        }

        return $session;
    }

    /**
     * Track a PDF open.
     *
     * @param int $userId
     * @param int $materialId
     * @param array $data
     * @return StudySession
     */
    public function trackPdfOpen(int $userId, int $materialId, array $data = []): StudySession
    {
        return $this->startSession($userId, 'pdf_opened', [
            'study_material_id' => $materialId,
            'study_plan_task_id' => $data['study_plan_task_id'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Track a video view.
     *
     * @param int $userId
     * @param int $materialId
     * @param array $data
     * @return StudySession
     */
    public function trackVideoView(int $userId, int $materialId, array $data = []): StudySession
    {
        return $this->startSession($userId, 'video_viewed', [
            'study_material_id' => $materialId,
            'study_plan_task_id' => $data['study_plan_task_id'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Track a practice session.
     *
     * @param int $userId
     * @param int $taskId
     * @param array $data
     * @return StudySession
     */
    public function trackPracticeSession(int $userId, int $taskId, array $data = []): StudySession
    {
        return $this->startSession($userId, 'practice_session', [
            'study_plan_task_id' => $taskId,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Track a quiz session.
     *
     * @param int $userId
     * @param int $taskId
     * @param array $data
     * @return StudySession
     */
    public function trackQuizSession(int $userId, int $taskId, array $data = []): StudySession
    {
        return $this->startSession($userId, 'quiz_session', [
            'study_plan_task_id' => $taskId,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Get user's study sessions.
     *
     * @param int $userId
     * @param array $filters
     * @param int $perPage
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getUserSessions(int $userId, array $filters = [], int $perPage = 20)
    {
        $query = StudySession::where('user_id', $userId);

        if (isset($filters['session_type'])) {
            $query->where('session_type', $filters['session_type']);
        }

        if (isset($filters['study_plan_task_id'])) {
            $query->where('study_plan_task_id', $filters['study_plan_task_id']);
        }

        if (isset($filters['study_material_id'])) {
            $query->where('study_material_id', $filters['study_material_id']);
        }

        if (isset($filters['date_from'])) {
            $query->where('started_at', '>=', Carbon::parse($filters['date_from']));
        }

        if (isset($filters['date_to'])) {
            $query->where('started_at', '<=', Carbon::parse($filters['date_to']));
        }

        return $query->with(['task', 'material'])
            ->orderBy('started_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Get study statistics for a user.
     *
     * @param int $userId
     * @param array $filters
     * @return array
     */
    public function getUserStudyStatistics(int $userId, array $filters = []): array
    {
        $query = StudySession::where('user_id', $userId);

        if (isset($filters['date_from'])) {
            $query->where('started_at', '>=', Carbon::parse($filters['date_from']));
        }

        if (isset($filters['date_to'])) {
            $query->where('started_at', '<=', Carbon::parse($filters['date_to']));
        }

        $sessions = $query->get();

        return [
            'total_sessions' => $sessions->count(),
            'total_study_time_seconds' => $sessions->sum('duration_seconds'),
            'total_study_time_minutes' => round($sessions->sum('duration_seconds') / 60, 2),
            'total_study_time_hours' => round($sessions->sum('duration_seconds') / 3600, 2),
            'average_session_duration' => $sessions->count() > 0 
                ? round($sessions->sum('duration_seconds') / $sessions->count(), 2) 
                : 0,
            'sessions_by_type' => $sessions->groupBy('session_type')->map->count(),
            'materials_viewed' => $sessions->where('session_type', 'note_viewed')->count(),
            'pdfs_opened' => $sessions->where('session_type', 'pdf_opened')->count(),
            'videos_viewed' => $sessions->where('session_type', 'video_viewed')->count(),
            'practice_sessions' => $sessions->where('session_type', 'practice_session')->count(),
            'quiz_sessions' => $sessions->where('session_type', 'quiz_session')->count(),
        ];
    }

    /**
     * Get study statistics for a specific task.
     *
     * @param int $taskId
     * @return array
     */
    public function getTaskStudyStatistics(int $taskId): array
    {
        $sessions = StudySession::where('study_plan_task_id', $taskId)->get();

        return [
            'total_sessions' => $sessions->count(),
            'total_study_time_seconds' => $sessions->sum('duration_seconds'),
            'total_study_time_minutes' => round($sessions->sum('duration_seconds') / 60, 2),
            'average_completion_percentage' => $sessions->count() > 0
                ? round($sessions->avg('completion_percentage'), 2)
                : 0,
            'sessions_by_type' => $sessions->groupBy('session_type')->map->count(),
        ];
    }

    /**
     * Check if task completion requirements are met.
     *
     * @param StudyPlanTask $task
     * @return array
     */
    public function checkTaskCompletionRequirements(StudyPlanTask $task): array
    {
        $requirements = $task->completionRequirements;
        $sessions = $task->studySessions;
        $results = [];

        foreach ($requirements as $requirement) {
            $isMet = false;
            $details = [];

            switch ($requirement->requirement_type) {
                case 'read_notes':
                    $noteViewed = $sessions->where('session_type', 'note_viewed')->count();
                    $isMet = $noteViewed > 0;
                    $details = ['notes_viewed' => $noteViewed];
                    break;

                case 'open_material':
                    $materialOpened = $sessions->where('session_type', 'material_opened')->count();
                    $isMet = $materialOpened > 0;
                    $details = ['materials_opened' => $materialOpened];
                    break;

                case 'minimum_time':
                    $totalTime = $sessions->sum('duration_seconds');
                    $requiredTime = (int) $requirement->requirement_value * 60; // Convert minutes to seconds
                    $isMet = $totalTime >= $requiredTime;
                    $details = [
                        'total_time_seconds' => $totalTime,
                        'required_time_seconds' => $requiredTime,
                    ];
                    break;

                case 'complete_questions':
                    $practiceSessions = $sessions->where('session_type', 'practice_session')->count();
                    $isMet = $practiceSessions > 0;
                    $details = ['practice_sessions' => $practiceSessions];
                    break;

                case 'complete_quiz':
                    $quizSessions = $sessions->where('session_type', 'quiz_session')->count();
                    $isMet = $quizSessions > 0;
                    $details = ['quiz_sessions' => $quizSessions];
                    break;

                case 'view_video':
                    $videoViewed = $sessions->where('session_type', 'video_viewed')->count();
                    $isMet = $videoViewed > 0;
                    $details = ['videos_viewed' => $videoViewed];
                    break;

                case 'review_materials':
                    $totalSessions = $sessions->whereIn('session_type', ['note_viewed', 'material_opened', 'pdf_opened'])->count();
                    $isMet = $totalSessions > 0;
                    $details = ['review_sessions' => $totalSessions];
                    break;
            }

            $results[] = [
                'requirement_id' => $requirement->id,
                'requirement_type' => $requirement->requirement_type,
                'requirement_value' => $requirement->requirement_value,
                'is_met' => $isMet,
                'details' => $details,
            ];

            // Update requirement status
            $requirement->update([
                'is_completed' => $isMet,
                'completed_at' => $isMet ? now() : null,
            ]);
        }

        return $results;
    }

    /**
     * Check if all task requirements are met.
     *
     * @param StudyPlanTask $task
     * @return bool
     */
    public function areAllRequirementsMet(StudyPlanTask $task): bool
    {
        $requirements = $task->completionRequirements;
        
        if ($requirements->isEmpty()) {
            return false;
        }

        return $requirements->every('is_completed');
    }
}
