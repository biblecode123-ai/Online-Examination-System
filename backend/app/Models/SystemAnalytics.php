<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * System Analytics Model
 * 
 * Tracks daily system-wide statistics:
 * - Total participants
 * - Total quiz attempts
 * - Average scores
 * - New premium users
 */
class SystemAnalytics extends Model
{
    use HasFactory;

    protected $table = 'system_analytics';

    protected $fillable = [
        'date',
        'total_participants',
        'total_attempts',
        'completed_attempts',
        'average_score',
        'average_accuracy',
        'new_premium_users',
        'total_quizzes',
    ];

    protected $casts = [
        'date' => 'date',
        'total_participants' => 'integer',
        'total_attempts' => 'integer',
        'completed_attempts' => 'integer',
        'average_score' => 'decimal:2',
        'average_accuracy' => 'decimal:2',
        'new_premium_users' => 'integer',
        'total_quizzes' => 'integer',
    ];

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
     * Record or update today's analytics
     */
    public static function recordDailyStats(array $stats): self
    {
        $today = today()->toDateString();
        
        return static::updateOrCreate(
            ['date' => $today],
            [
                'total_participants' => $stats['total_participants'] ?? 0,
                'total_attempts' => $stats['total_attempts'] ?? 0,
                'completed_attempts' => $stats['completed_attempts'] ?? 0,
                'average_score' => $stats['average_score'] ?? 0,
                'average_accuracy' => $stats['average_accuracy'] ?? 0,
                'new_premium_users' => $stats['new_premium_users'] ?? 0,
                'total_quizzes' => $stats['total_quizzes'] ?? 0,
            ]
        );
    }

    /**
     * Increment today's participants count
     */
    public static function incrementParticipants(): void
    {
        $today = today()->toDateString();
        $analytics = static::firstOrCreate(
            ['date' => $today],
            [
                'total_participants' => 0,
                'total_attempts' => 0,
                'completed_attempts' => 0,
                'average_score' => 0,
                'average_accuracy' => 0,
                'new_premium_users' => 0,
                'total_quizzes' => 0,
            ]
        );

        $analytics->increment('total_participants');
    }

    /**
     * Increment today's attempt count
     */
    public static function incrementAttempts(bool $completed = false): void
    {
        $today = today()->toDateString();
        $analytics = static::firstOrCreate(
            ['date' => $today],
            [
                'total_participants' => 0,
                'total_attempts' => 0,
                'completed_attempts' => 0,
                'average_score' => 0,
                'average_accuracy' => 0,
                'new_premium_users' => 0,
                'total_quizzes' => 0,
            ]
        );

        $analytics->increment('total_attempts');
        
        if ($completed) {
            $analytics->increment('completed_attempts');
        }
    }

    /**
     * Get today's summary
     */
    public static function getTodaySummary(): array
    {
        $today = static::today()->first();

        if (!$today) {
            return [
                'total_participants' => 0,
                'total_attempts' => 0,
                'completed_attempts' => 0,
                'average_score' => '0.0',
                'average_accuracy' => '0.0%',
                'completion_rate' => '0.0%',
            ];
        }

        $completionRate = $today->total_attempts > 0 
            ? ($today->completed_attempts / $today->total_attempts) * 100 
            : 0;

        return [
            'total_participants' => $today->total_participants,
            'total_attempts' => $today->total_attempts,
            'completed_attempts' => $today->completed_attempts,
            'average_score' => number_format((float) $today->average_score, 1),
            'average_accuracy' => number_format((float) $today->average_accuracy, 1) . '%',
            'completion_rate' => number_format((float) $completionRate, 1) . '%',
        ];
    }

    /**
     * Get analytics for date range
     */
    public static function getRangeSummary(string $startDate, string $endDate): array
    {
        $stats = static::betweenDates($startDate, $endDate)
            ->selectRaw('
                SUM(total_participants) as total_participants,
                SUM(total_attempts) as total_attempts,
                SUM(completed_attempts) as completed_attempts,
                AVG(average_score) as avg_score,
                AVG(average_accuracy) as avg_accuracy,
                SUM(new_premium_users) as new_premium_users
            ')
            ->first();

        $totalAttempts = (int) $stats->total_attempts;
        $completedAttempts = (int) $stats->completed_attempts;
        $completionRate = $totalAttempts > 0 
            ? ($completedAttempts / $totalAttempts) * 100 
            : 0;

        return [
            'total_participants' => (int) $stats->total_participants,
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'average_score' => number_format((float) $stats->avg_score, 1),
            'average_accuracy' => number_format((float) $stats->avg_accuracy, 1) . '%',
            'completion_rate' => number_format((float) $completionRate, 1) . '%',
            'new_premium_users' => (int) $stats->new_premium_users,
            'days_tracked' => static::betweenDates($startDate, $endDate)->count(),
        ];
    }
}
