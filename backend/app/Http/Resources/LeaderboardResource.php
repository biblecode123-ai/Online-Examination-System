<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class LeaderboardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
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
            
            // Include relationships when loaded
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
            
            // Computed properties
            'is_top_performer' => $this->rank <= 3,
            'is_winner' => $this->rank === 1,
            'is_runner_up' => $this->rank === 2,
            'is_second_runner_up' => $this->rank === 3,
            'is_top_10' => $this->rank <= 10,
            'has_high_score' => $this->score > 80,
            'has_perfect_score' => $this->score === 100,
            'has_perfect_accuracy' => $this->accuracy_rate === 100,
            'has_excellent_performance' => $this->score >= 90 && $this->accuracy_rate >= 90,
            'is_fast_completion' => $this->time_taken && $this->time_taken < 300, // Less than 5 minutes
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
            
            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('leaderboard.index'), function () {
                return [
                    'rank' => $this->rank,
                    'score' => $this->score,
                    'user_name' => $this->whenLoaded('student', function () {
                        return $this->student->name;
                    }),
                    'type' => $this->leaderboard_type,
                    'performance_level' => $this->getPerformanceLevel(),
                    'rank_badge' => $this->getRankBadge(),
                ];
            }),
            
            'detailed' => $this->when($request->routeIs('leaderboard.show'), function () {
                return [
                    'full_performance' => [
                        'score' => $this->score,
                        'accuracy' => $this->accuracy_rate,
                        'time_taken' => $this->time_taken,
                        'rank' => $this->rank,
                        'efficiency' => $this->calculateEfficiency(),
                        'grade' => $this->getPerformanceGrade(),
                    ],
                    'user_details' => $this->whenLoaded('student'),
                    'exam_details' => $this->whenLoaded('exam'),
                    'achievements' => $this->getAchievements(),
                    'performance_metrics' => [
                        'score_percentage' => $this->score . '%',
                        'accuracy_formatted' => round($this->accuracy_rate, 2) . '%',
                        'speed_rating' => $this->getSpeedRating(),
                        'time_efficiency' => $this->getTimeEfficiency(),
                    ],
                ];
            }),
            
            'competitive' => $this->when($request->routeIs('leaderboard.daily') || 
                $request->routeIs('leaderboard.weekly') || 
                $request->routeIs('leaderboard.monthly') || 
                $request->routeIs('leaderboard.all-time'), function () {
                return [
                    'position' => $this->rank,
                    'score' => $this->score,
                    'time_taken' => $this->time_taken,
                    'user_info' => $this->whenLoaded('student', function () {
                        return [
                            'name' => $this->student->name,
                            'telegram_username' => $this->student->telegram_username,
                        ];
                    }),
                    'performance_metrics' => [
                        'accuracy' => $this->accuracy_rate,
                        'speed' => $this->time_taken,
                        'efficiency' => $this->calculateEfficiency(),
                    ],
                    'rank_info' => [
                        'badge' => $this->getRankBadge(),
                        'level' => $this->getPerformanceLevel(),
                        'is_top_performer' => $this->rank <= 3,
                    ],
                ];
            }),
            
            'exam_specific' => $this->when($request->routeIs('leaderboard.exam'), function () {
                return [
                    'rank' => $this->rank,
                    'score' => $this->score,
                    'accuracy' => $this->accuracy_rate,
                    'time_taken' => $this->time_taken,
                    'exam_info' => $this->whenLoaded('exam', function () {
                        return [
                            'title' => $this->exam->exam_title,
                            'total_time' => $this->exam->total_time,
                        ];
                    }),
                    'performance_analysis' => [
                        'time_efficiency' => $this->getTimeEfficiency(),
                        'accuracy_level' => $this->getAccuracyLevel(),
                    ],
                ];
            }),
            
            'user_positions' => $this->when($request->routeIs('leaderboard.user'), function () {
                return [
                    'position' => $this->rank,
                    'score' => $this->score,
                    'type' => $this->leaderboard_type,
                    'performance_summary' => [
                        'level' => $this->getPerformanceLevel(),
                        'grade' => $this->getPerformanceGrade(),
                        'achievements' => $this->getAchievements(),
                    ],
                    'comparison' => [
                        'above_average' => $this->score > 70,
                        'top_quarter' => $this->rank <= $this->getTotalEntries() / 4,
                        'improvement_potential' => $this->getImprovementPotential(),
                    ],
                ];
            }),
            
            'analytics' => $this->when($request->routeIs('leaderboard.statistics') || $request->routeIs('leaderboard.top'), function () {
                return [
                    'rank' => $this->rank,
                    'score' => $this->score,
                    'performance_data' => [
                        'score_tier' => $this->getScoreTier(),
                        'accuracy_tier' => $this->getAccuracyTier(),
                        'speed_tier' => $this->getSpeedTier(),
                        'overall_rating' => $this->calculateOverallRating(),
                    ],
                    'user_context' => $this->whenLoaded('student', function () {
                        return [
                            'name' => $this->student->name,
                            'role' => $this->student->role?->slug ?? null,
                        ];
                    }),
                    'analytics_metrics' => [
                        'efficiency_score' => $this->calculateEfficiency(),
                        'performance_index' => $this->getPerformanceIndex(),
                        'competitive_rank' => $this->getCompetitiveRank(),
                    ],
                ];
            }),
        ];
    }
    
    /**
     * Get human-readable leaderboard type label.
     *
     * @return string
     */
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
    
    /**
     * Get rank badge information.
     *
     * @return array
     */
    private function getRankBadge()
    {
        $badges = [
            1 => ['type' => 'gold', 'label' => '🥇 Champion', 'color' => '#FFD700', 'css_class' => 'badge-gold'],
            2 => ['type' => 'silver', 'label' => '🥈 Runner-up', 'color' => '#C0C0C0', 'css_class' => 'badge-silver'],
            3 => ['type' => 'bronze', 'label' => '🥉 Third Place', 'color' => '#CD7F32', 'css_class' => 'badge-bronze'],
        ];
        
        return $badges[$this->rank] ?? ['type' => 'standard', 'label' => "#{$this->rank}", 'color' => '#6B7280', 'css_class' => 'badge-standard'];
    }
    
    /**
     * Get performance level based on score and accuracy.
     *
     * @return string
     */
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
    
    /**
     * Get achievements based on performance.
     *
     * @return array
     */
    private function getAchievements()
    {
        $achievements = [];
        
        if ($this->rank === 1) {
            $achievements[] = ['name' => 'Champion', 'description' => 'Ranked #1 on leaderboard', 'icon' => '🏆'];
        }
        
        if ($this->score === 100) {
            $achievements[] = ['name' => 'Perfect Score', 'description' => 'Achieved maximum score', 'icon' => '💯'];
        }
        
        if ($this->accuracy_rate === 100) {
            $achievements[] = ['name' => 'Perfect Accuracy', 'description' => '100% accuracy rate', 'icon' => '🎯'];
        }
        
        if ($this->time_taken && $this->time_taken < 300) { // Less than 5 minutes
            $achievements[] = ['name' => 'Speed Demon', 'description' => 'Completed in record time', 'icon' => '⚡'];
        }
        
        if ($this->rank <= 10) {
            $achievements[] = ['name' => 'Top 10', 'description' => 'Ranked in top 10', 'icon' => '🌟'];
        }
        
        if ($this->score >= 90 && $this->accuracy_rate >= 90) {
            $achievements[] = ['name' => 'Excellence', 'description' => 'Excellent performance', 'icon' => '⭐'];
        }
        
        return $achievements;
    }
    
    /**
     * Calculate efficiency score based on accuracy and time.
     *
     * @return float
     */
    private function calculateEfficiency()
    {
        if (!$this->time_taken || $this->time_taken === 0) {
            return 0;
        }
        
        // Efficiency = (Score / Time) * Accuracy Factor
        $timeFactor = max(1, $this->time_taken / 60); // Convert to minutes
        $accuracyFactor = $this->accuracy_rate / 100;
        
        return round(($this->score / $timeFactor) * $accuracyFactor, 2);
    }
    
    /**
     * Get performance grade.
     *
     * @return string
     */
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
    
    /**
     * Get speed rating based on time taken.
     *
     * @return string
     */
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
     * Get streak information from the quiz-engine Streak model.
     * Falls back to zeros when no streak row exists yet (or the streaks
     * table is absent — legacy/smoke environments without the migration).
     *
     * @return array
     */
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
    
    /**
     * Format time taken in human readable format.
     *
     * @param  int  $seconds
     * @return string
     */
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
    
    /**
     * Get total entries for comparison.
     *
     * @return int
     */
    private function getTotalEntries()
    {
        return \App\Models\Leaderboard::where('leaderboard_type', $this->leaderboard_type)->count();
    }
    
    /**
     * Get improvement potential.
     *
     * @return string
     */
    private function getImprovementPotential()
    {
        if ($this->score >= 90) return 'Minimal';
        if ($this->score >= 80) return 'Low';
        if ($this->score >= 70) return 'Moderate';
        if ($this->score >= 60) return 'High';
        return 'Very High';
    }
    
    /**
     * Get score tier.
     *
     * @return string
     */
    private function getScoreTier()
    {
        if ($this->score >= 95) return 'Elite';
        if ($this->score >= 85) return 'Excellent';
        if ($this->score >= 75) return 'Good';
        if ($this->score >= 65) return 'Average';
        return 'Below Average';
    }
    
    /**
     * Get accuracy tier.
     *
     * @return string
     */
    private function getAccuracyTier()
    {
        if ($this->accuracy_rate >= 95) return 'Perfect';
        if ($this->accuracy_rate >= 85) return 'Excellent';
        if ($this->accuracy_rate >= 75) return 'Good';
        if ($this->accuracy_rate >= 65) return 'Average';
        return 'Needs Work';
    }
    
    /**
     * Get speed tier.
     *
     * @return string
     */
    private function getSpeedTier()
    {
        if (!$this->time_taken) return 'Unknown';
        
        if ($this->time_taken < 60) return 'Lightning';
        if ($this->time_taken < 120) return 'Very Fast';
        if ($this->time_taken < 180) return 'Fast';
        if ($this->time_taken < 300) return 'Normal';
        return 'Slow';
    }
    
    /**
     * Calculate overall rating.
     *
     * @return float
     */
    private function calculateOverallRating()
    {
        $scoreWeight = 0.4;
        $accuracyWeight = 0.3;
        $speedWeight = 0.3;
        
        $scoreRating = $this->score / 100;
        $accuracyRating = $this->accuracy_rate / 100;
        $speedRating = $this->time_taken ? max(0, (300 - $this->time_taken) / 300) : 0.5;
        
        return round(($scoreRating * $scoreWeight) + ($accuracyRating * $accuracyWeight) + ($speedRating * $speedWeight), 2);
    }
    
    /**
     * Get performance index.
     *
     * @return float
     */
    private function getPerformanceIndex()
    {
        return round(($this->score * 0.5) + ($this->accuracy_rate * 0.3) + ($this->calculateEfficiency() * 0.2), 2);
    }
    
    /**
     * Get competitive rank.
     *
     * @return string
     */
    private function getCompetitiveRank()
    {
        if ($this->rank === 1) return 'Champion';
        if ($this->rank <= 3) return 'Medalist';
        if ($this->rank <= 10) return 'Elite';
        if ($this->rank <= 25) return 'Competitive';
        if ($this->rank <= 50) return 'Above Average';
        return 'Developing';
    }
    
    /**
     * Get time efficiency.
     *
     * @return float
     */
    private function getTimeEfficiency()
    {
        if (!$this->time_taken || !$this->exam) return 0;
        
        $expectedTime = $this->exam->total_time ?? 300; // Default 5 minutes
        return round(($expectedTime / max($this->time_taken, 1)) * 100, 2);
    }
    
    /**
     * Get accuracy level.
     *
     * @return string
     */
    private function getAccuracyLevel()
    {
        if ($this->accuracy_rate >= 95) return 'Expert';
        if ($this->accuracy_rate >= 85) return 'Advanced';
        if ($this->accuracy_rate >= 75) return 'Proficient';
        if ($this->accuracy_rate >= 65) return 'Intermediate';
        return 'Beginner';
    }
}
