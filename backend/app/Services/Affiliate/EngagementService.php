<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\Affiliate\AffiliateUserEngagement;
use App\Models\ExamAttempt;
use App\Models\StudentAnswer;
use App\Models\UserActivityLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EngagementService
{
    public function __construct(
        protected SettingsService $settings
    ) {}

    /**
     * Aggregate daily engagement for all attributed users.
     */
    public function aggregateDaily(?Carbon $date = null): array
    {
        $date = $date ?? Carbon::yesterday();
        $dateStr = $date->format('Y-m-d');
        $results = ['created' => 0, 'updated' => 0];

        // Get all active attributions with their users
        $attributions = AffiliateUserAttribution::with('user')
            ->whereHas('promoter', function ($q) {
                $q->where('status', 'active');
            })
            ->get();

        foreach ($attributions as $attribution) {
            $userId = $attribution->user_id;
            $promoterId = $attribution->promoter_id;

            // Gather daily metrics
            $sessions = UserActivityLog::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->count();

            $pageViews = UserActivityLog::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->where('activity_type', 'page_view')
                ->count();

            $studyMinutes = UserActivityLog::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->where('activity_type', 'study')
                ->sum('duration_minutes');

            $examsStarted = ExamAttempt::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->count();

            $examsCompleted = ExamAttempt::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->where('status', 'completed')
                ->count();

            $questionsAnswered = StudentAnswer::whereHas('examAttempt', function ($q) use ($userId, $date) {
                $q->where('user_id', $userId)->whereDate('created_at', $date);
            })->count();

            $videosWatched = UserActivityLog::where('user_id', $userId)
                ->whereDate('created_at', $date)
                ->where('activity_type', 'video_view')
                ->count();

            // Check for return visit (has activity on a previous day)
            $returnVisit = UserActivityLog::where('user_id', $userId)
                ->whereDate('created_at', '<', $dateStr)
                ->exists();

            // Calculate engagement score (customizable formula)
            $engagementScore = $this->calculateEngagementScore(
                $sessions, $pageViews, $studyMinutes,
                $examsStarted, $examsCompleted, $questionsAnswered,
                $videosWatched
            );

            // Upsert engagement record
            try {
                $engagement = AffiliateUserEngagement::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'engagement_date' => $date,
                    ],
                    [
                        'promoter_id' => $promoterId,
                        'sessions' => $sessions,
                        'page_views' => $pageViews,
                        'study_minutes' => $studyMinutes,
                        'exams_started' => $examsStarted,
                        'exams_completed' => $examsCompleted,
                        'questions_answered' => $questionsAnswered,
                        'videos_watched' => $videosWatched,
                        'return_visit' => $returnVisit,
                        'engagement_score' => $engagementScore,
                    ]
                );

                if ($engagement->wasRecentlyCreated) {
                    $results['created']++;
                } else {
                    $results['updated']++;
                }
            } catch (\Exception $e) {
                Log::error('Failed to aggregate engagement', [
                    'user_id' => $userId,
                    'date' => $dateStr,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Daily engagement aggregated', [
            'date' => $dateStr,
            'results' => $results,
        ]);

        return $results;
    }

    /**
     * Calculate engagement score based on activity metrics.
     * Formula: weighted combination of different activity types.
     */
    protected function calculateEngagementScore(
        int $sessions,
        int $pageViews,
        int $studyMinutes,
        int $examsStarted,
        int $examsCompleted,
        int $questionsAnswered,
        int $videosWatched
    ): float {
        $score = 0;

        $score += min($sessions * 5, 30);        // Max 30 for sessions
        $score += min($pageViews * 0.5, 20);      // Max 20 for page views
        $score += min($studyMinutes * 2, 40);     // Max 40 for study time
        $score += min($examsStarted * 10, 30);    // Max 30 for exams
        $score += min($examsCompleted * 20, 40);  // Max 40 for completions
        $score += min($questionsAnswered * 1, 20); // Max 20 for questions
        $score += min($videosWatched * 5, 20);    // Max 20 for videos

        return min($score, 100); // Cap at 100
    }
}
