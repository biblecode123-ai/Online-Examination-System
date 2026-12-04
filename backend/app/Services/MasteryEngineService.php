<?php

namespace App\Services;

use App\Models\StudyQuiz;
use App\Models\StudyQuizAnswer;
use App\Models\StudySession;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\StudentTopicPerformance;
use App\Models\StudentMasteryProfile;
use App\Models\Course;
use App\Models\Topic;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MasteryEngineService
{
    private const QUIZ_MASTERY_WEIGHT = 0.35;
    private const ACCURACY_MASTERY_WEIGHT = 0.30;
    private const CONSISTENCY_MASTERY_WEIGHT = 0.20;
    private const IMPROVEMENT_MASTERY_WEIGHT = 0.15;

    private const STRONG_THRESHOLD = 80;
    private const WEAK_THRESHOLD = 50;

    /**
     * Calculate and persist mastery for a student (overall + per-course + per-topic).
     */
    public function calculateMastery(int $studentId): array
    {
        $overall = $this->calculateOverallMastery($studentId);
        $courseMasteries = $this->calculatePerCourseMastery($studentId);
        $topicMasteries = $this->calculatePerTopicMastery($studentId);

        $this->persistProfile($studentId, null, null, $overall);

        foreach ($courseMasteries as $courseMastery) {
            $this->persistProfile($studentId, $courseMastery['reference_id'], null, $courseMastery);
        }

        foreach ($topicMasteries as $topicMastery) {
            $this->persistProfile($studentId, null, $topicMastery['reference_id'], $topicMastery);
        }

        return [
            'overall' => $overall,
            'by_course' => $courseMasteries,
            'by_topic' => $topicMasteries,
        ];
    }

    /**
     * Get the cached mastery profile for a student.
     */
    public function getMasteryProfile(int $studentId): ?StudentMasteryProfile
    {
        return StudentMasteryProfile::where('student_id', $studentId)
            ->whereNull('course_id')
            ->whereNull('topic_id')
            ->latest('calculated_at')
            ->first();
    }

    /**
     * Get mastery breakdown by course for a student.
     */
    public function getCourseMasteries(int $studentId): \Illuminate\Support\Collection
    {
        return StudentMasteryProfile::where('student_id', $studentId)
            ->whereNotNull('course_id')
            ->whereNull('topic_id')
            ->with('course:id,name')
            ->latest('calculated_at')
            ->get()
            ->unique('course_id');
    }

    /**
     * Get mastery breakdown by topic for a student, optionally filtered by course.
     */
    public function getTopicMasteries(int $studentId, ?int $courseId = null): \Illuminate\Support\Collection
    {
        $query = StudentMasteryProfile::where('student_id', $studentId)
            ->whereNotNull('topic_id')
            ->with('topic:id,topic_name', 'course:id,name');

        if ($courseId) {
            $query->where('course_id', $courseId);
        }

        return $query->latest('calculated_at')
            ->get()
            ->unique('topic_id');
    }

    /**
     * Calculate overall mastery for a student.
     */
    private function calculateOverallMastery(int $studentId): array
    {
        $quizMastery = $this->calculateQuizMastery($studentId);
        $accuracyMastery = $this->calculateAccuracyMastery($studentId);
        $consistencyMastery = $this->calculateConsistencyMastery($studentId);
        $improvementMastery = $this->calculateImprovementMastery($studentId);

        $overall = $this->weightedAverage([
            self::QUIZ_MASTERY_WEIGHT => $quizMastery['score'],
            self::ACCURACY_MASTERY_WEIGHT => $accuracyMastery['score'],
            self::CONSISTENCY_MASTERY_WEIGHT => $consistencyMastery['score'],
            self::IMPROVEMENT_MASTERY_WEIGHT => $improvementMastery['score'],
        ]);

        $previousProfile = $this->getLatestProfile($studentId, null, null);
        $previousMastery = $previousProfile ? (float) $previousProfile->overall_mastery : 0;

        $weakAreas = $this->identifyWeakAreas($studentId);
        $strongAreas = $this->identifyStrongAreas($studentId);
        $recommendations = $this->generateRecommendations($overall, $weakAreas, $strongAreas, $quizMastery, $accuracyMastery, $consistencyMastery);

        return [
            'overall_mastery' => round($overall, 2),
            'quiz_mastery' => round($quizMastery['score'], 2),
            'accuracy_mastery' => round($accuracyMastery['score'], 2),
            'consistency_mastery' => round($consistencyMastery['score'], 2),
            'improvement_mastery' => round($improvementMastery['score'], 2),
            'total_quizzes_taken' => $quizMastery['total_quizzes'],
            'total_questions_answered' => $accuracyMastery['total_answered'],
            'total_correct_answers' => $accuracyMastery['total_correct'],
            'total_wrong_answers' => $accuracyMastery['total_wrong'],
            'consecutive_days_studied' => $consistencyMastery['consecutive_days'],
            'longest_streak' => $consistencyMastery['longest_streak'],
            'average_quiz_score' => round($quizMastery['average_score'], 2),
            'previous_mastery' => round($previousMastery, 2),
            'weak_areas' => $weakAreas,
            'strong_areas' => $strongAreas,
            'recommendations' => $recommendations,
            'calculated_at' => now()->toDateTimeString(),
        ];
    }

    /**
     * Quiz mastery: based on average quiz scores and quiz completion count.
     */
    private function calculateQuizMastery(int $studentId): array
    {
        $quizzes = StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->get();

        $totalQuizzes = $quizzes->count();
        $averageScore = $totalQuizzes > 0
            ? $quizzes->avg(fn($q) => $q->size > 0 ? ($q->score / $q->size) * 100 : 0)
            : 0;

        $volumeBonus = min($totalQuizzes * 2, 20);
        $score = min($averageScore + $volumeBonus, 100);

        return [
            'score' => $score,
            'total_quizzes' => $totalQuizzes,
            'average_score' => $averageScore,
        ];
    }

    /**
     * Accuracy mastery: based on total correct vs total answered across all quizzes.
     */
    private function calculateAccuracyMastery(int $studentId): array
    {
        $answers = StudyQuizAnswer::whereHas('quiz', function ($q) use ($studentId) {
            $q->where('student_id', $studentId)->where('status', 'completed');
        })->get();

        $totalAnswered = $answers->count();
        $totalCorrect = $answers->where('is_correct', true)->count();
        $accuracy = $totalAnswered > 0 ? ($totalCorrect / $totalAnswered) * 100 : 0;

        return [
            'score' => round($accuracy, 2),
            'total_answered' => $totalAnswered,
            'total_correct' => $totalCorrect,
            'total_wrong' => $totalAnswered - $totalCorrect,
        ];
    }

    /**
     * Consistency mastery: based on study streaks and regular study patterns.
     */
    private function calculateConsistencyMastery(int $studentId): array
    {
        $sessions = StudySession::where('user_id', $studentId)
            ->whereNotNull('ended_at')
            ->orderBy('started_at', 'asc')
            ->get();

        if ($sessions->isEmpty()) {
            return ['score' => 0, 'consecutive_days' => 0, 'longest_streak' => 0];
        }

        $studyDays = $sessions->map(fn($s) => $s->started_at->toDateString())->unique()->sort()->values();
        $longestStreak = $this->calculateLongestStreak($studyDays);
        $currentStreak = $this->calculateCurrentStreak($studyDays);

        $totalDaysStudied = $studyDays->count();
        $daysSinceFirst = now()->diffInDays($studyDays->first());
        $regularity = $daysSinceFirst > 0 ? min(($totalDaysStudied / $daysSinceFirst) * 100, 100) : 0;

        $streakScore = min($longestStreak * 5, 40);
        $currentStreakScore = min($currentStreak * 3, 30);
        $regularityScore = $regularity * 0.3;

        $score = min($streakScore + $currentStreakScore + $regularityScore, 100);

        return [
            'score' => round($score, 2),
            'consecutive_days' => $currentStreak,
            'longest_streak' => $longestStreak,
        ];
    }

    /**
     * Improvement mastery: compare recent performance to older performance.
     */
    private function calculateImprovementMastery(int $studentId): array
    {
        $recentQuizzes = StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(14))
            ->get();

        $olderQuizzes = StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->where('created_at', '<', now()->subDays(14))
            ->get();

        if ($recentQuizzes->isEmpty() && $olderQuizzes->isEmpty()) {
            return ['score' => 50, 'trend' => 'no_data'];
        }

        $recentAvg = $recentQuizzes->isNotEmpty()
            ? $recentQuizzes->avg(fn($q) => $q->size > 0 ? ($q->score / $q->size) * 100 : 0)
            : 0;

        $olderAvg = $olderQuizzes->isNotEmpty()
            ? $olderQuizzes->avg(fn($q) => $q->size > 0 ? ($q->score / $q->size) * 100 : 0)
            : 0;

        if ($olderQuizzes->isEmpty()) {
            $score = min($recentAvg + 10, 100);
            $trend = 'new_learner';
        } else {
            $diff = $recentAvg - $olderAvg;
            $score = max(0, min(50 + $diff, 100));
            $trend = $diff > 5 ? 'improving' : ($diff < -5 ? 'declining' : 'stable');
        }

        return [
            'score' => round($score, 2),
            'trend' => $trend,
            'recent_average' => round($recentAvg, 2),
            'older_average' => round($olderAvg, 2),
        ];
    }

    /**
     * Calculate per-course mastery for a student.
     */
    private function calculatePerCourseMastery(int $studentId): array
    {
        $courseIds = StudyQuizAnswer::whereHas('quiz', function ($q) use ($studentId) {
            $q->where('student_id', $studentId)->where('status', 'completed');
        })->whereHas('question', function ($q) {
            $q->whereNotNull('course_id');
        })->with('question.course')
            ->get()
            ->pluck('question.course_id')
            ->unique()
            ->filter();

        $results = [];
        foreach ($courseIds as $courseId) {
            $answers = StudyQuizAnswer::whereHas('quiz', function ($q) use ($studentId) {
                $q->where('student_id', $studentId)->where('status', 'completed');
            })->whereHas('question', function ($q) use ($courseId) {
                $q->where('course_id', $courseId);
            })->get();

            $total = $answers->count();
            $correct = $answers->where('is_correct', true)->count();
            $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;

            $results[] = [
                'reference_id' => $courseId,
                'reference_name' => Course::find($courseId)?->name ?? "Course #{$courseId}",
                'overall_mastery' => $score,
                'total_questions_answered' => $total,
                'total_correct_answers' => $correct,
                'total_wrong_answers' => $total - $correct,
                'calculated_at' => now()->toDateTimeString(),
            ];
        }

        return $results;
    }

    /**
     * Calculate per-topic mastery for a student.
     */
    private function calculatePerTopicMastery(int $studentId): array
    {
        $topicPerformances = StudentTopicPerformance::where('student_id', $studentId)
            ->with('topic')
            ->get();

        $results = [];
        foreach ($topicPerformances as $tp) {
            $score = $tp->total_questions > 0
                ? round(($tp->correct_answers / $tp->total_questions) * 100, 2)
                : 0;

            $topic = $tp->topic;
            $courseId = $topic?->chapter?->course_id;

            $results[] = [
                'reference_id' => $tp->topic_id,
                'reference_name' => $topic?->topic_name ?? "Topic #{$tp->topic_id}",
                'course_id' => $courseId,
                'overall_mastery' => $score,
                'total_questions_answered' => $tp->total_questions,
                'total_correct_answers' => $tp->correct_answers,
                'total_wrong_answers' => $tp->wrong_answers,
                'calculated_at' => now()->toDateTimeString(),
            ];
        }

        return $results;
    }

    /**
     * Identify weak areas (mastery < 50%).
     */
    private function identifyWeakAreas(int $studentId): array
    {
        $topicPerformances = StudentTopicPerformance::where('student_id', $studentId)
            ->with('topic')
            ->get()
            ->filter(fn($tp) => $tp->total_questions > 0)
            ->map(fn($tp) => [
                'topic_id' => $tp->topic_id,
                'topic_name' => $tp->topic?->topic_name ?? "Topic #{$tp->topic_id}",
                'mastery_score' => round(($tp->correct_answers / $tp->total_questions) * 100, 2),
            ])
            ->filter(fn($item) => $item['mastery_score'] < self::WEAK_THRESHOLD)
            ->sortBy('mastery_score')
            ->values()
            ->toArray();

        return $topicPerformances;
    }

    /**
     * Identify strong areas (mastery >= 80%).
     */
    private function identifyStrongAreas(int $studentId): array
    {
        $topicPerformances = StudentTopicPerformance::where('student_id', $studentId)
            ->with('topic')
            ->get()
            ->filter(fn($tp) => $tp->total_questions > 0)
            ->map(fn($tp) => [
                'topic_id' => $tp->topic_id,
                'topic_name' => $tp->topic?->topic_name ?? "Topic #{$tp->topic_id}",
                'mastery_score' => round(($tp->correct_answers / $tp->total_questions) * 100, 2),
            ])
            ->filter(fn($item) => $item['mastery_score'] >= self::STRONG_THRESHOLD)
            ->sortByDesc('mastery_score')
            ->values()
            ->toArray();

        return $topicPerformances;
    }

    /**
     * Generate actionable recommendations based on mastery data.
     */
    private function generateRecommendations(
        float $overallMastery,
        array $weakAreas,
        array $strongAreas,
        array $quizMastery,
        array $accuracyMastery,
        array $consistencyMastery
    ): array {
        $recommendations = [];

        if ($overallMastery < 30) {
            $recommendations[] = 'Start with basic materials and focus on building foundational understanding.';
        } elseif ($overallMastery < 60) {
            $recommendations[] = 'Continue studying regularly. Focus on weak areas to improve overall mastery.';
        } elseif ($overallMastery < 80) {
            $recommendations[] = 'Good progress! Challenge yourself with harder questions to reach advanced mastery.';
        } else {
            $recommendations[] = 'Excellent mastery! Maintain consistency and help peers to reinforce your knowledge.';
        }

        if (count($weakAreas) > 0) {
            $topicNames = array_slice(array_column($weakAreas, 'topic_name'), 0, 3);
            $recommendations[] = 'Focus on weak topics: ' . implode(', ', $topicNames) . '.';
        }

        if ($quizMastery['total_quizzes'] < 5) {
            $recommendations[] = 'Take more quizzes to improve your mastery assessment accuracy.';
        }

        if ($accuracyMastery['total_answered'] > 0) {
            $accuracy = ($accuracyMastery['total_correct'] / $accuracyMastery['total_answered']) * 100;
            if ($accuracy < 50) {
                $recommendations[] = 'Review concepts before attempting quizzes. Your accuracy needs improvement.';
            }
        }

        if ($consistencyMastery['consecutive_days'] < 3) {
            $recommendations[] = 'Study more consistently. Try to study at least 3 days in a row to build a streak.';
        }

        if ($consistencyMastery['longest_streak'] < 7) {
            $recommendations[] = 'Aim for a 7-day study streak to significantly boost your consistency mastery.';
        }

        return $recommendations;
    }

    /**
     * Persist a mastery profile record.
     */
    private function persistProfile(int $studentId, ?int $courseId, ?int $topicId, array $data): void
    {
        $existing = $this->getLatestProfile($studentId, $courseId, $topicId);

        StudentMasteryProfile::updateOrCreate(
            [
                'student_id' => $studentId,
                'course_id' => $courseId,
                'topic_id' => $topicId,
            ],
            array_merge($data, [
                'previous_mastery' => $existing ? $existing->overall_mastery : 0,
                'calculated_at' => now(),
            ])
        );
    }

    /**
     * Get the latest profile for a student/course/topic combination.
     */
    private function getLatestProfile(int $studentId, ?int $courseId, ?int $topicId): ?StudentMasteryProfile
    {
        return StudentMasteryProfile::where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->where('topic_id', $topicId)
            ->latest('calculated_at')
            ->first();
    }

    /**
     * Calculate longest streak from sorted unique study days.
     */
    private function calculateLongestStreak($studyDays): int
    {
        if ($studyDays->isEmpty()) return 0;

        $longest = 1;
        $current = 1;

        for ($i = 1; $i < $studyDays->count(); $i++) {
            $prev = Carbon::parse($studyDays[$i - 1]);
            $curr = Carbon::parse($studyDays[$i]);

            if ($prev->diffInDays($curr) === 1) {
                $current++;
                $longest = max($longest, $current);
            } else {
                $current = 1;
            }
        }

        return $longest;
    }

    /**
     * Calculate current streak ending today or yesterday.
     */
    private function calculateCurrentStreak($studyDays): int
    {
        if ($studyDays->isEmpty()) return 0;

        $streak = 0;
        $checkDate = now()->toDateString();

        if (!$studyDays->contains($checkDate)) {
            $checkDate = now()->subDay()->toDateString();
            if (!$studyDays->contains($checkDate)) {
                return 0;
            }
        }

        while ($studyDays->contains($checkDate)) {
            $streak++;
            $checkDate = Carbon::parse($checkDate)->subDay()->toDateString();
        }

        return $streak;
    }

    /**
     * Weighted average from weight => score pairs.
     */
    private function weightedAverage(array $pairs): float
    {
        $totalWeight = array_sum(array_keys($pairs));
        if ($totalWeight === 0) return 0;

        $sum = 0;
        foreach ($pairs as $weight => $score) {
            $sum += $weight * $score;
        }

        return $sum / $totalWeight;
    }
}
