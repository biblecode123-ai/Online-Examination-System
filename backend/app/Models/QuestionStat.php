<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuestionStat extends Model
{
    use HasFactory;

    protected $table = 'question_stats';

    protected $fillable = [
        'exam_id',
        'question_id',
        'total_attempts',
        'correct_answers',
        'wrong_answers',
        'skipped_answers',
        'average_score',
        'unique_users_count',
        'difficulty_index',
        'average_time_seconds',
        'total_time_seconds',
        'difficulty_score',
        'difficulty_level',
        'confidence_score',
        'hint_used_count',
        'ai_explanation_count',
        'bookmark_count',
        'report_count',
        'last_attempted_at',
    ];

    protected $casts = [
        'total_attempts' => 'integer',
        'correct_answers' => 'integer',
        'wrong_answers' => 'integer',
        'skipped_answers' => 'integer',
        'average_score' => 'decimal:2',
        'unique_users_count' => 'integer',
        'difficulty_index' => 'decimal:4',
        'average_time_seconds' => 'decimal:2',
        'total_time_seconds' => 'decimal:2',
        'difficulty_score' => 'decimal:2',
        'hint_used_count' => 'integer',
        'ai_explanation_count' => 'integer',
        'bookmark_count' => 'integer',
        'report_count' => 'integer',
        'last_attempted_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    /**
     * Record an answer and update all statistics.
     */
    public function recordAnswer(bool $isCorrect = false, bool $isSkipped = false, int $timeTaken = 0): void
    {
        $this->total_attempts += 1;

        if ($isSkipped) {
            $this->skipped_answers += 1;
        } elseif ($isCorrect) {
            $this->correct_answers += 1;
        } else {
            $this->wrong_answers += 1;
        }

        if ($timeTaken > 0) {
            $this->total_time_seconds += $timeTaken;
            $this->average_time_seconds = $this->total_time_seconds / $this->total_attempts;
        }

        $this->recalculateDifficulty();
        $this->last_attempted_at = now();
        $this->save();
    }

    /**
     * Recalculate difficulty and confidence scores.
     */
    public function recalculateDifficulty(): void
    {
        if ($this->total_attempts > 0) {
            $correctRate = ($this->correct_answers / $this->total_attempts) * 100;
            $this->difficulty_index = $this->correct_answers / $this->total_attempts;
            $this->difficulty_score = round($correctRate, 2);
            $this->difficulty_level = self::getDifficultyLevel($correctRate);
        }

        $this->confidence_score = self::getConfidenceLevel($this->total_attempts);
    }

    /**
     * Get difficulty level from correct rate percentage.
     */
    public static function getDifficultyLevel(float $correctRate): string
    {
        if ($correctRate >= 90) return 'very easy';
        if ($correctRate >= 75) return 'easy';
        if ($correctRate >= 50) return 'medium';
        if ($correctRate >= 25) return 'hard';
        return 'very hard';
    }

    /**
     * Get confidence level from total attempts.
     */
    public static function getConfidenceLevel(int $totalAttempts): string
    {
        if ($totalAttempts >= 100) return 'high';
        if ($totalAttempts >= 30) return 'medium';
        return 'low';
    }

    /**
     * Increment hint usage counter.
     */
    public function incrementHintUsage(): void
    {
        $this->increment('hint_used_count');
    }

    /**
     * Increment AI explanation counter.
     */
    public function incrementAiExplanation(): void
    {
        $this->increment('ai_explanation_count');
    }

    /**
     * Increment bookmark counter.
     */
    public function incrementBookmark(): void
    {
        $this->increment('bookmark_count');
    }

    /**
     * Increment report counter.
     */
    public function incrementReport(): void
    {
        $this->increment('report_count');
    }
}
