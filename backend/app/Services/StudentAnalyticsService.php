<?php

namespace App\Services;

use App\Models\StudentMasteryProfile;
use App\Models\StudentTopicPerformance;
use App\Models\StudyQuiz;
use App\Models\StudySession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class StudentAnalyticsService
{
    /**
     * Get comprehensive analytics for a student.
     */
    public function getStudentAnalytics(int $studentId): array
    {
        return [
            'quiz_summary' => $this->getQuizSummary($studentId),
            'study_summary' => $this->getStudySummary($studentId),
            'topic_mastery' => $this->getTopicMasterySummary($studentId),
            'weak_areas' => $this->getWeakAreas($studentId),
            'strong_areas' => $this->getStrongAreas($studentId),
            'study_streak' => $this->getStudyStreak($studentId),
            'weekly_activity' => $this->getWeeklyActivity($studentId),
            'recent_quizzes' => $this->getRecentQuizzes($studentId, 5),
            'improvement_trend' => $this->getImprovementTrend($studentId),
        ];
    }

    /**
     * Get quiz summary stats.
     */
    public function getQuizSummary(int $studentId): array
    {
        $quizzes = StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->get();

        $totalQuizzes = $quizzes->count();
        $totalQuestions = $quizzes->sum('size');
        $totalCorrect = $quizzes->sum('score');
        $averageScore = $totalQuestions > 0 ? round(($totalCorrect / $totalQuestions) * 100, 2) : 0;

        return [
            'total_quizzes' => $totalQuizzes,
            'total_questions_attempted' => $totalQuestions,
            'total_correct' => $totalCorrect,
            'average_score' => $averageScore,
            'best_score' => $quizzes->max('score'),
            'worst_score' => $quizzes->min('score'),
        ];
    }

    /**
     * Get study session summary.
     */
    public function getStudySummary(int $studentId): array
    {
        $sessions = StudySession::where('user_id', $studentId)->get();

        $totalSessions = $sessions->count();
        $totalMinutes = 0;
        foreach ($sessions as $session) {
            if ($session->started_at && $session->ended_at) {
                $totalMinutes += $session->started_at->diffInMinutes($session->ended_at);
            }
        }

        return [
            'total_sessions' => $totalSessions,
            'total_minutes' => round($totalMinutes),
            'total_hours' => round($totalMinutes / 60, 2),
            'avg_session_minutes' => $totalSessions > 0 ? round($totalMinutes / $totalSessions) : 0,
        ];
    }

    /**
     * Get topic mastery summary.
     */
    public function getTopicMasterySummary(int $studentId): array
    {
        $performances = StudentTopicPerformance::where('student_id', $studentId)
            ->where('total_questions', '>', 0)
            ->get();

        if ($performances->isEmpty()) {
            return ['average_mastery' => 0, 'topics_attempted' => 0, 'breakdown' => []];
        }

        $breakdown = $performances->map(fn($p) => [
            'topic_id' => $p->topic_id,
            'topic_name' => $p->topic?->topic_name ?? $p->topic?->name,
            'total_questions' => $p->total_questions,
            'correct_answers' => $p->correct_answers,
            'mastery_score' => $p->total_questions > 0
                ? round(($p->correct_answers / $p->total_questions) * 100, 2)
                : 0,
        ])->toArray();

        $averageMastery = $performances->avg(fn($p) =>
            $p->total_questions > 0 ? ($p->correct_answers / $p->total_questions) * 100 : 0
        );

        return [
            'average_mastery' => round($averageMastery, 2),
            'topics_attempted' => $performances->count(),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Get weak areas (topics below 50% mastery).
     */
    public function getWeakAreas(int $studentId): array
    {
        return StudentTopicPerformance::where('student_id', $studentId)
            ->where('total_questions', '>', 0)
            ->get()
            ->filter(fn($p) => ($p->correct_answers / $p->total_questions) * 100 < 50)
            ->map(fn($p) => [
                'topic_id' => $p->topic_id,
                'topic_name' => $p->topic?->topic_name ?? $p->topic?->name,
                'mastery_score' => round(($p->correct_answers / $p->total_questions) * 100, 2),
                'total_questions' => $p->total_questions,
                'wrong_answers' => $p->wrong_answers,
            ])
            ->sortBy('mastery_score')
            ->values()
            ->toArray();
    }

    /**
     * Get strong areas (topics above 80% mastery).
     */
    public function getStrongAreas(int $studentId): array
    {
        return StudentTopicPerformance::where('student_id', $studentId)
            ->where('total_questions', '>', 0)
            ->get()
            ->filter(fn($p) => ($p->correct_answers / $p->total_questions) * 100 >= 80)
            ->map(fn($p) => [
                'topic_id' => $p->topic_id,
                'topic_name' => $p->topic?->topic_name ?? $p->topic?->name,
                'mastery_score' => round(($p->correct_answers / $p->total_questions) * 100, 2),
                'total_questions' => $p->total_questions,
                'correct_answers' => $p->correct_answers,
            ])
            ->sortByDesc('mastery_score')
            ->values()
            ->toArray();
    }

    /**
     * Get current study streak (consecutive days with study activity).
     */
    public function getStudyStreak(int $studentId): array
    {
        $sessions = StudySession::where('user_id', $studentId)
            ->whereNotNull('started_at')
            ->orderBy('started_at', 'desc')
            ->get();

        if ($sessions->isEmpty()) {
            return ['current_streak' => 0, 'longest_streak' => 0];
        }

        $dates = $sessions->map(fn($s) => $s->started_at->toDateString())->unique()->sort()->values();

        // Current streak
        $currentStreak = 0;
        $checkDate = Carbon::today();
        foreach ($dates->reverse() as $date) {
            if ($date === $checkDate->toDateString()) {
                $currentStreak++;
                $checkDate->subDay();
            } elseif ($date === $checkDate->toDateString()) {
                // Allow today
                $currentStreak++;
                $checkDate->subDay();
            } else {
                break;
            }
        }

        // Longest streak
        $longestStreak = 0;
        $streak = 1;
        for ($i = 1; $i < $dates->count(); $i++) {
            $prev = Carbon::parse($dates[$i - 1]);
            $curr = Carbon::parse($dates[$i]);
            if ($prev->diffInDays($curr) === 1) {
                $streak++;
            } else {
                $longestStreak = max($longestStreak, $streak);
                $streak = 1;
            }
        }
        $longestStreak = max($longestStreak, $streak);

        return [
            'current_streak' => $currentStreak,
            'longest_streak' => $longestStreak,
        ];
    }

    /**
     * Get activity for the last 7 days.
     */
    public function getWeeklyActivity(int $studentId): array
    {
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $daySessions = StudySession::where('user_id', $studentId)
                ->whereDate('started_at', $date)
                ->count();

            $dayMinutes = 0;
            StudySession::where('user_id', $studentId)
                ->whereDate('started_at', $date)
                ->get()
                ->each(function ($s) use (&$dayMinutes) {
                    if ($s->started_at && $s->ended_at) {
                        $dayMinutes += $s->started_at->diffInMinutes($s->ended_at);
                    }
                });

            $days[] = [
                'date' => $date->toDateString(),
                'sessions' => $daySessions,
                'minutes' => round($dayMinutes),
            ];
        }

        return $days;
    }

    /**
     * Get recent quizzes.
     */
    public function getRecentQuizzes(int $studentId, int $limit = 5): array
    {
        return StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn($q) => [
                'id' => $q->id,
                'score' => $q->score,
                'total' => $q->size,
                'percentage' => $q->size > 0 ? round(($q->score / $q->size) * 100, 2) : 0,
                'created_at' => $q->created_at,
            ])
            ->toArray();
    }

    /**
     * Get improvement trend: weekly average scores over the last 8 weeks.
     */
    public function getImprovementTrend(int $studentId): array
    {
        $weeks = [];
        for ($i = 7; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd = Carbon::now()->subWeeks($i)->endOfWeek();

            $weekQuizzes = StudyQuiz::where('student_id', $studentId)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$weekStart, $weekEnd])
                ->get();

            $avgScore = 0;
            if ($weekQuizzes->isNotEmpty()) {
                $avgScore = $weekQuizzes->avg(fn($q) => $q->size > 0 ? ($q->score / $q->size) * 100 : 0);
            }

            $weeks[] = [
                'week_start' => $weekStart->toDateString(),
                'quizzes_taken' => $weekQuizzes->count(),
                'average_score' => round($avgScore, 2),
            ];
        }

        return $weeks;
    }
}
