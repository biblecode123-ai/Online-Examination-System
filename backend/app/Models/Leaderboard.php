<?php

namespace App\Models;

use App\Traits\DeltaSyncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\Leaderboard
 *
 * @property int $id
 * @property int|null $exam_id
 * @property int $student_id
 * @property string $score
 * @property int $correct_answers
 * @property int $wrong_answers
 * @property int $skipped_answers
 * @property \Illuminate\Support\Carbon|null $period_start
 * @property \Illuminate\Support\Carbon|null $period_end
 * @property int $participation_count
 * @property int $total_questions
 * @property int $rank
 * @property int $time_taken
 * @property string|null $leaderboard_type
 * @property string|null $mode
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam|null $exam
 * @property-read \App\Models\User $student
 * @property-read float $accuracy_rate
 * @property-read float $average_score
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard byType(string $type)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard inPeriod(\Carbon\Carbon $start, ?\Carbon\Carbon $end = null)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard query()
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard since(\Carbon\Carbon $lastSyncTime)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereCorrectAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereLeaderboardType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereMode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereParticipationCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard wherePeriodEnd($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard wherePeriodStart($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereRank($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereScore($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereSkippedAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereStudentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereTimeTaken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereTotalQuestions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard whereWrongAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Leaderboard withoutTrashed()
 * @mixin \Eloquent
 */
class Leaderboard extends Model
{
    use HasFactory, SoftDeletes, DeltaSyncable;

    protected $fillable = [
        'exam_id',
        'category_id',
        'student_id',
        'score',
        'total_points',
        'correct_answers',
        'wrong_answers',
        'skipped_answers',
        'period_start',
        'period_end',
        'participation_count',
        'total_questions',
        'rank',
        'time_taken',
        'leaderboard_type',
        'mode',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'category_id' => 'integer',
        'student_id' => 'integer',
        'score' => 'decimal:2',
        'correct_answers' => 'integer',
        'wrong_answers' => 'integer',
        'skipped_answers' => 'integer',
        'period_start' => 'date',
        'period_end' => 'date',
        'participation_count' => 'integer',
        'total_questions' => 'integer',
        'rank' => 'integer',
        'time_taken' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the columns to sync for delta sync.
     * Only returns essential columns to minimize data transfer.
     */
    public function getSyncColumns(): array
    {
        return [
            'id',
            'student_id',
            'exam_id',
            'score',
            'rank',
            'time_taken',
            'leaderboard_type',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Get the user that owns the leaderboard entry.
     */
    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * Get the exam for this leaderboard entry.
     */
    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    /**
     * Get the category for this leaderboard entry.
     */
    public function category()
    {
        return $this->belongsTo(ExamCategory::class, 'category_id');
    }

    /**
     * Get accuracy rate (computed).
     */
    public function getAccuracyRateAttribute(): float
    {
        if ($this->total_questions > 0) {
            return round(($this->correct_answers / $this->total_questions) * 100, 2);
        }
        return 0.0;
    }

    /**
     * Get average score (computed from participation). Falls back to the
     * stored average_score column when present, else score / participation.
     */
    public function getAverageScoreAttribute(): float
    {
        if (isset($this->attributes['average_score']) && $this->attributes['average_score'] !== null) {
            return round((float) $this->attributes['average_score'], 2);
        }
        if ($this->participation_count > 0) {
            return round($this->score / $this->participation_count, 2);
        }
        return 0.0;
    }

    /**
     * Get the period start date based on leaderboard type.
     */
    public function getPeriodStartDate(): ?\Carbon\Carbon
    {
        if ($this->period_start) {
            return \Carbon\Carbon::parse($this->period_start);
        }

        $now = now();
        switch ($this->leaderboard_type) {
            case 'daily':
                return $now->copy()->startOfDay();
            case 'weekly':
                return $now->copy()->startOfWeek();
            case 'monthly':
                return $now->copy()->startOfMonth();
            case 'yearly':
                return $now->copy()->startOfYear();
            default:
                return null;
        }
    }

    /**
     * Get the period end date based on leaderboard type.
     */
    public function getPeriodEndDate(): ?\Carbon\Carbon
    {
        if ($this->period_end) {
            return \Carbon\Carbon::parse($this->period_end);
        }

        $now = now();
        switch ($this->leaderboard_type) {
            case 'daily':
                return $now->copy()->endOfDay();
            case 'weekly':
                return $now->copy()->endOfWeek();
            case 'monthly':
                return $now->copy()->endOfMonth();
            case 'yearly':
                return $now->copy()->endOfYear();
            default:
                return null;
        }
    }

    /**
     * Scope to get leaderboard by type.
     */
    public function scopeByType($query, $type)
    {
        return $query->where('leaderboard_type', $type);
    }

    /**
     * Scope to get leaderboard within a period.
     */
    public function scopeInPeriod($query, \Carbon\Carbon $start, ?\Carbon\Carbon $end = null)
    {
        $query->where('period_start', '>=', $start);
        
        if ($end) {
            $query->where('period_end', '<=', $end);
        }
        
        return $query;
    }

    /**
     * Scope to get entries since last sync.
     */
    public function scopeSince($query, \Carbon\Carbon $lastSyncTime)
    {
        return $query->where('updated_at', '>', $lastSyncTime);
    }

    /**
     * Get formatted score with appropriate precision.
     */
    public function getFormattedScoreAttribute(): string
    {
        return number_format($this->score, 2);
    }

    /**
     * Get formatted time taken.
     */
    public function getFormattedTimeAttribute(): string
    {
        $minutes = floor($this->time_taken / 60);
        $seconds = $this->time_taken % 60;
        
        return sprintf('%02d:%02d', $minutes, $seconds);
    }

    /**
     * Get performance grade based on score.
     */
    public function getGradeAttribute(): string
    {
        if ($this->score >= 90) return 'A';
        if ($this->score >= 80) return 'B';
        if ($this->score >= 70) return 'C';
        if ($this->score >= 60) return 'D';
        return 'F';
    }

    /**
     * Check if this is a high performance entry.
     */
    public function isHighPerformance(): bool
    {
        return $this->score >= 85 && $this->accuracy_rate >= 80;
    }

    /**
     * Check if this is a perfect score.
     */
    public function isPerfect(): bool
    {
        return $this->score == 100 && $this->accuracy_rate == 100;
    }
}
