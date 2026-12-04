<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * User Daily Analytics Model
 * 
 * Tracks daily performance for each user:
 * - Points earned per day
 * - Correct/incorrect answers
 * - Quizzes attempted/completed
 * - Accuracy rate
 */
class UserDailyAnalytics extends Model
{
    use HasFactory;

    protected $table = 'user_daily_analytics';

    protected $fillable = [
        'user_id',
        'date',
        'points_earned',
        'correct_answers',
        'incorrect_answers',
        'quizzes_attempted',
        'quizzes_completed',
        'accuracy_rate',
        'active_study_seconds',
        'reading_sessions_count',
        'short_notes_started',
        'short_notes_completed',
    ];

    protected $casts = [
        'date' => 'date',
        'points_earned' => 'integer',
        'correct_answers' => 'integer',
        'incorrect_answers' => 'integer',
        'quizzes_attempted' => 'integer',
        'quizzes_completed' => 'integer',
        'accuracy_rate' => 'decimal:2',
        'active_study_seconds' => 'integer',
        'reading_sessions_count' => 'integer',
        'short_notes_started' => 'integer',
        'short_notes_completed' => 'integer',
    ];

    /**
     * Get the user for this analytics record
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope: Today's analytics
     */
    public function scopeToday($query)
    {
        return $query->whereDate('date', today());
    }

    /**
     * Scope: For a specific date
     */
    public function scopeForDate($query, string $date)
    {
        return $query->whereDate('date', $date);
    }

    /**
     * Scope: Date range
     */
    public function scopeBetweenDates($query, string $startDate, string $endDate)
    {
        return $query->whereBetween('date', [$startDate, $endDate]);
    }

    /**
     * Add quiz results to today's analytics
     */
    public static function recordQuizAttempt(int $userId, int $points, int $correct, int $incorrect, bool $completed = true): self
    {
        $today = today()->toDateString();
        
        $analytics = static::firstOrCreate(
            ['user_id' => $userId, 'date' => $today],
            [
                'points_earned' => 0,
                'correct_answers' => 0,
                'incorrect_answers' => 0,
                'quizzes_attempted' => 0,
                'quizzes_completed' => 0,
                'accuracy_rate' => 0,
                'active_study_seconds' => 0,
                'reading_sessions_count' => 0,
                'short_notes_started' => 0,
                'short_notes_completed' => 0,
            ]
        );

        $analytics->points_earned += $points;
        $analytics->correct_answers += $correct;
        $analytics->incorrect_answers += $incorrect;
        $analytics->quizzes_attempted++;
        
        if ($completed) {
            $analytics->quizzes_completed++;
        }

        // Recalculate accuracy
        $total = $analytics->correct_answers + $analytics->incorrect_answers;
        $analytics->accuracy_rate = $total > 0 ? ($analytics->correct_answers / $total) * 100 : 0;
        
        $analytics->save();

        return $analytics;
    }

    /**
     * Add study activity to today's analytics
     */
    public static function recordStudyActivity(int $userId, int $seconds, bool $started = false, bool $completed = false): self
    {
        $today = today()->toDateString();
        
        $analytics = static::firstOrCreate(
            ['user_id' => $userId, 'date' => $today],
            [
                'points_earned' => 0,
                'correct_answers' => 0,
                'incorrect_answers' => 0,
                'quizzes_attempted' => 0,
                'quizzes_completed' => 0,
                'accuracy_rate' => 0,
                'active_study_seconds' => 0,
                'reading_sessions_count' => 0,
                'short_notes_started' => 0,
                'short_notes_completed' => 0,
            ]
        );

        $analytics->active_study_seconds += $seconds;
        if ($started) {
            $analytics->short_notes_started++;
            $analytics->reading_sessions_count++;
        }
        
        if ($completed) {
            $analytics->short_notes_completed++;
        }
        
        $analytics->save();

        return $analytics;
    }

    /**
     * Get formatted accuracy
     */
    public function getFormattedAccuracy(): string
    {
        return number_format((float) $this->accuracy_rate, 1) . '%';
    }

    /**
     * Get daily breakdown for user (last X days)
     */
    public static function getDailyBreakdown(int $userId, int $days = 30): array
    {
        $startDate = now()->subDays($days)->toDateString();
        $endDate = now()->toDateString();

        return static::where('user_id', $userId)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'desc')
            ->get()
            ->map(function ($record) {
                return [
                    'date' => $record->date->toDateString(),
                    'points_earned' => $record->points_earned,
                    'correct_answers' => $record->correct_answers,
                    'incorrect_answers' => $record->incorrect_answers,
                    'quizzes_attempted' => $record->quizzes_attempted,
                    'quizzes_completed' => $record->quizzes_completed,
                    'accuracy_rate' => $record->getFormattedAccuracy(),
                ];
            })
            ->toArray();
    }

    /**
     * Get overall stats for user
     */
    public static function getOverallStats(int $userId): array
    {
        $stats = static::where('user_id', $userId)
            ->selectRaw('
                SUM(points_earned) as total_points,
                SUM(correct_answers) as total_correct,
                SUM(incorrect_answers) as total_incorrect,
                SUM(quizzes_attempted) as total_attempted,
                SUM(quizzes_completed) as total_completed,
                COUNT(DISTINCT date) as active_days
            ')
            ->first();

        $totalAnswers = $stats->total_correct + $stats->total_incorrect;
        $accuracy = $totalAnswers > 0 ? ($stats->total_correct / $totalAnswers) * 100 : 0;

        return [
            'total_points' => (int) $stats->total_points,
            'total_correct' => (int) $stats->total_correct,
            'total_incorrect' => (int) $stats->total_incorrect,
            'total_attempted' => (int) $stats->total_attempted,
            'total_completed' => (int) $stats->total_completed,
            'active_days' => (int) $stats->active_days,
            'accuracy_rate' => number_format((float) $accuracy, 1) . '%',
        ];
    }
}
