<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\StudentAnswer
 *
 * @property int $id
 * @property int $attempt_id
 * @property int $question_id
 * @property string|null $selected_option
 * @property bool $is_correct
 * @property int|null $points
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property int|null $selected_option_id
 * @property string|null $answer_text
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\ExamAttempt $attempt
 * @property-read \App\Models\Question $question
 * @property-read \App\Models\QuestionOption|null $selectedOption
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer query()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereAnswerText($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereAnsweredAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereAttemptId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereIsCorrect($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer wherePoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereSelectedOption($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentAnswer whereSelectedOptionId($value)
 * @mixin \Eloquent
 */
class StudentAnswer extends Model
{
    use HasFactory, SoftDeletes;

    public $timestamps = false;

    protected $fillable = [
        'attempt_id',
        'question_id',
        'selected_option',
        'selected_option_id',
        'answer_text',
        'is_correct',
        'points',
        'answered_at',
        'time_taken_seconds',
        'confidence_level',
        'metadata',
        'initial_selected_option_id',
        'answer_change_count',
        'first_answered_at',
        'question_snapshot',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'time_taken_seconds' => 'integer',
        'confidence_level' => 'integer',
        'metadata' => 'array',
        'answer_change_count' => 'integer',
        'first_answered_at' => 'datetime',
        'question_snapshot' => 'array',
        'points' => 'integer',
        'answered_at' => 'datetime',
        'time_taken_seconds' => 'integer',
        'confidence_level' => 'integer',
        'metadata' => 'array',
    ];

    public function attempt()
    {
        return $this->belongsTo(ExamAttempt::class, 'attempt_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    public function selectedOption()
    {
        return $this->belongsTo(QuestionOption::class, 'selected_option_id');
    }

    /**
     * Evaluate the answer correctness based on question type.
     *
     * @return bool
     */
    public function evaluate()
    {
        $question = $this->question;
        
        if (!$question) {
            return false;
        }

        // Handle multiple choice questions
        if ($question->question_type === 'multiple_choice' || $question->question_type === 'mcq') {
            if ($this->selected_option_id) {
                $correctOption = $question->options()->where('is_correct', true)->first();
                if ($correctOption && $correctOption->id == $this->selected_option_id) {
                    return true;
                }
            }
        }
        
        // Handle true/false questions
        if ($question->question_type === 'true_false') {
            $correctOption = $question->options()->where('is_correct', true)->first();
            if ($correctOption && $correctOption->id == $this->selected_option_id) {
                return true;
            }
        }
        
        // Handle fill-in-the-blank questions - compare answer text
        if ($question->question_type === 'blank') {
            if ($this->answer_text && $question->answer) {
                // Case-insensitive comparison, trim whitespace
                return strtolower(trim($this->answer_text)) === strtolower(trim($question->answer));
            }
        }
        
        // Handle matching questions - requires both options to match correctly
        if ($question->question_type === 'matching') {
            // Matching questions require manual evaluation
            // For now, return false - can be graded manually
            return false;
        }
        
        // Handle text/essay answers (requires manual evaluation, default to false)
        if ($question->question_type === 'text' || $question->question_type === 'essay') {
            // For essay questions, we'll need manual evaluation
            // For now, return false - can be graded manually
            return false;
        }

        return false;
    }

    /**
     * Calculate points earned for this answer.
     *
     * @return int
     */
    public function calculatePoints()
    {
        if (!$this->is_correct) {
            return 0;
        }

        // Points are stored in the exam_questions pivot table
        $examQuestion = ExamQuestion::where('exam_id', $this->attempt->exam_id)
            ->where('question_id', $this->question_id)
            ->first();

        return $examQuestion ? $examQuestion->points : 1;
    }
}
