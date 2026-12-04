<?php

namespace App\Http\Resources\V1\Leaderboard;

use Illuminate\Http\Resources\Json\JsonResource;

class LeaderboardResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'exam_id' => $this->exam_id,
            'quiz_id' => $this->quiz_id,
            'score' => $this->score,
            'total_points' => $this->total_points,
            'points_earned' => $this->points_earned,
            'time_taken' => $this->time_taken,
            'accuracy_rate' => $this->accuracy_rate,
            'leaderboard_type' => $this->leaderboard_type,
            'rank' => $this->rank,
            'mode' => $this->mode,
            'correct_answers' => $this->correct_answers,
            'total_questions' => $this->total_questions,
            'wrong_answers' => $this->wrong_answers,
            'skipped_answers' => $this->skipped_answers,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    // role is now a belongsTo relation, not a string column.
                    'role' => $this->student->role?->slug ?? null,
                    'telegram_username' => $this->student->telegram_username,
                    // User exposes the avatar column, not profile_image.
                    'profile_image' => $this->student->avatar ?? null,
                ];
            }),

            'exam' => $this->whenLoaded('exam', function () {
                return [
                    'id' => $this->exam->id,
                    'exam_title' => $this->exam->exam_title,
                    'total_time' => $this->exam->total_time,
                    'category_id' => $this->exam->category_id,
                ];
            }),

            'quiz' => $this->whenLoaded('quiz', function () {
                return [
                    'id' => $this->quiz->id,
                    'title' => $this->quiz->title,
                    'date' => $this->quiz->date,
                    'total_questions' => $this->quiz->total_questions,
                ];
            }),

            'is_top_performer' => $this->rank <= 3,
            'is_winner' => $this->rank === 1,
            'is_runner_up' => $this->rank === 2,
            'is_second_runner_up' => $this->rank === 3,
            'is_top_10' => $this->rank <= 10,
            'has_high_score' => $this->score > 80,
            'has_perfect_score' => $this->score === 100,
            'has_perfect_accuracy' => $this->accuracy_rate === 100,
            'has_excellent_performance' => $this->score >= 90 && $this->accuracy_rate >= 90,
            'is_fast_completion' => $this->time_taken && $this->time_taken < 300,
            'time_taken_minutes' => $this->when($this->time_taken,
                round($this->time_taken / 60, 2)
            ),
            'time_taken_formatted' => $this->when($this->time_taken,
                $this->formatTime($this->time_taken)
            ),
            'accuracy_percentage' => $this->when($this->accuracy_rate,
                round($this->accuracy_rate, 2) . '%'
            ),
            'leaderboard_type_label' => $this->getLeaderboardTypeLabel(),
            'rank_badge' => $this->getRankBadge(),
            'performance_level' => $this->getPerformanceLevel(),
            'efficiency_score' => $this->calculateEfficiency(),
            'performance_grade' => $this->getPerformanceGrade(),
            'speed_rating' => $this->getSpeedRating(),
            'streak_info' => $this->getStreakInfo(),
        ];
    }

    private function getLeaderboardTypeLabel()
    {
        $labels = [
            'daily' => 'Daily',
            'weekly' => 'Weekly',
            'monthly' => 'Monthly',
            'all_time' => 'All Time',
            'exam_specific' => 'Exam Specific',
        ];

        return $labels[$this->leaderboard_type] ?? 'Unknown';
    }

    private function getRankBadge()
    {
        $badges = [
            1 => ['type' => 'gold', 'label' => '🥇 Champion', 'color' => '#FFD700', 'css_class' => 'badge-gold'],
            2 => ['type' => 'silver', 'label' => '🥈 Runner-up', 'color' => '#C0C0C0', 'css_class' => 'badge-silver'],
            3 => ['type' => 'bronze', 'label' => '🥉 Third Place', 'color' => '#CD7F32', 'css_class' => 'badge-bronze'],
        ];

        return $badges[$this->rank] ?? ['type' => 'standard', 'label' => "#{$this->rank}", 'color' => '#6B7280', 'css_class' => 'badge-standard'];
    }

    private function getPerformanceLevel()
    {
        if ($this->score >= 90 && $this->accuracy_rate >= 90) {
            return 'Excellent';
        } elseif ($this->score >= 80 && $this->accuracy_rate >= 80) {
            return 'Very Good';
        } elseif ($this->score >= 70 && $this->accuracy_rate >= 70) {
            return 'Good';
        } elseif ($this->score >= 60 && $this->accuracy_rate >= 60) {
            return 'Average';
        } else {
            return 'Needs Improvement';
        }
    }

    private function calculateEfficiency()
    {
        if (!$this->time_taken || $this->time_taken === 0) {
            return 0;
        }

        $timeFactor = max(1, $this->time_taken / 60);
        $accuracyFactor = $this->accuracy_rate / 100;

        return round(($this->score / $timeFactor) * $accuracyFactor, 2);
    }

    private function getPerformanceGrade()
    {
        $score = ($this->score + $this->accuracy_rate) / 2;

        if ($score >= 95) return 'A+';
        if ($score >= 90) return 'A';
        if ($score >= 85) return 'B+';
        if ($score >= 80) return 'B';
        if ($score >= 75) return 'C+';
        if ($score >= 70) return 'C';
        if ($score >= 65) return 'D+';
        if ($score >= 60) return 'D';
        return 'F';
    }

    private function getSpeedRating()
    {
        if (!$this->time_taken) return 'Unknown';

        if ($this->time_taken < 60) return 'Lightning Fast';
        if ($this->time_taken < 120) return 'Very Fast';
        if ($this->time_taken < 180) return 'Fast';
        if ($this->time_taken < 300) return 'Normal';
        if ($this->time_taken < 600) return 'Slow';
        return 'Very Slow';
    }

    /**
     * Memoized per-request guard so the metadata query runs once, not per row.
     */
    private function streakTableExists(): bool
    {
        static $exists = null;
        if ($exists === null) {
            $exists = \Illuminate\Support\Facades\Schema::hasTable('streaks');
        }
        return $exists;
    }

    private function getStreakInfo()
    {
        if (!$this->streakTableExists()) {
            return ['current_streak' => 0, 'best_streak' => 0, 'streak_type' => 'wins'];
        }

        $streak = \App\Models\Streak::where('user_id', $this->student_id)->first();

        return [
            'current_streak' => $streak->current_streak ?? 0,
            'best_streak' => $streak->longest_streak ?? 0,
            'streak_type' => 'quiz',
        ];
    }

    private function formatTime($seconds)
    {
        if ($seconds < 60) {
            return "{$seconds}s";
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return "{$minutes}m {$remainingSeconds}s";
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return "{$hours}h {$minutes}m";
        }
    }
}
