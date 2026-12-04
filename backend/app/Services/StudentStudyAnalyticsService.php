<?php

namespace App\Services;

use App\Models\UserDailyAnalytics;
use App\Models\ReadingSession;
use Illuminate\Support\Facades\DB;

class StudentStudyAnalyticsService
{
    public function getAnalytics(int $userId, string $period = '30d'): array
    {
        $days = match ($period) {
            'today' => 1,
            '7d' => 7,
            '90d' => 90,
            default => 30, // 30d
        };

        $startDate = now()->subDays($days)->toDateString();

        $dailyStats = UserDailyAnalytics::where('user_id', $userId)
            ->where('date', '>=', $startDate)
            ->orderBy('date', 'asc')
            ->get();

        $totalActiveSeconds = $dailyStats->sum('active_study_seconds');
        $totalSessions = $dailyStats->sum('reading_sessions_count');
        $totalNotesCompleted = $dailyStats->sum('short_notes_completed');

        return [
            'summary' => [
                'total_active_seconds' => $totalActiveSeconds,
                'total_sessions' => $totalSessions,
                'total_notes_completed' => $totalNotesCompleted,
                'average_session_duration' => $totalSessions > 0 ? $totalActiveSeconds / $totalSessions : 0,
            ],
            'daily' => $dailyStats->map(fn($d) => [
                'date' => $d->date->toDateString(),
                'active_seconds' => $d->active_study_seconds,
            ]),
            'recent_activity' => ReadingSession::where('user_id', $userId)
                ->with('studyMaterial:id,title')
                ->latest('last_activity_at')
                ->take(5)
                ->get()
                ->map(fn($s) => [
                    'material' => $s->studyMaterial->title ?? 'Unknown',
                    'active_seconds' => $s->active_seconds,
                    'status' => $s->status,
                    'last_activity' => $s->last_activity_at,
                ]),
        ];
    }
}
