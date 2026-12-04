<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * App\Models\Question
 *
 * @property int $id
 * @property mixed $question_text
 * @property string|null $question_image
 * @property string $question_type
 * @property int|null $topic_id
 * @property int $created_by
 * @property bool $approved
 * @property mixed|null $explanation
 * @property mixed|null $answer
 * @property int $points
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\BlankAnswer|null $blankAnswer
 * @property-read \App\Models\User $createdBy
 * @property-read \App\Models\User $creator
 * @property-read \App\Models\EssayAnswer|null $essayAnswer
 * @property-read \App\Models\Exam|null $exam
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\QuestionImage> $images
 * @property-read int|null $images_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MatchingPair> $matchingPairs
 * @property-read int|null $matching_pairs_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\QuestionOption> $options
 * @property-read int|null $options_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\QuestionOption> $questionOptions
 * @property-read int|null $question_options_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\StudentAnswer> $studentAnswers
 * @property-read int|null $student_answers_count
 * @property-read \App\Models\Topic|null $topic
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Question newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Question newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Question query()
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereAnswer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereApproved($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereExplanation($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question wherePoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereQuestionImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereQuestionText($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereQuestionType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereTopicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Question whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Question extends Model
{
    use HasFactory;


    protected $fillable = [
        'question_text',
        'question_image',
        'question_type',
        'topic_id',
        'sub_topic_id',
        'course_id',
        'chapter_id',
        'difficulty',
        'domain',
        'bloom_level',
        'difficulty_level',
        'answer',
        'explanation',
        'points',
        'created_by',
        'approved',
        'images',
        'related_questions',
        'order_number',
        'passage_id',
        'group_id',
        'exam_id',
        'visualization_type',
        'visualization_data',
        'visualization_image_prompt',
        'visualization_generated',
    ];

    protected $casts = [
        'approved' => 'boolean',
        'question_text' => \App\Casts\ConditionalEncryption::class,
        'answer' => \App\Casts\ConditionalEncryption::class,
        'explanation' => \App\Casts\ConditionalEncryption::class,
        'visualization_data' => 'array',
        'visualization_generated' => 'boolean',
    ];

    protected $pendingExamId = null;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($question) {
            $attrs = $question->getAttributes();
            if (array_key_exists('exam_id', $attrs)) {
                $question->pendingExamId = $attrs['exam_id'];
                $question->offsetUnset('exam_id');
            }
        });

        static::created(function ($question) {
            if ($question->pendingExamId) {
                DB::table('exam_questions')->insert([
                    'exam_id' => $question->pendingExamId,
                    'question_id' => $question->id,
                    'order_number' => $question->order_number ?? 0,
                    'points' => $question->points ?? 1,
                    'created_at' => $question->created_at ?? now(),
                    'updated_at' => $question->updated_at ?? now(),
                ]);
            }
        });
    }

    public function subTopic()
    {
        return $this->belongsTo(SubTopic::class, 'sub_topic_id');
    }

    public function topic()
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function chapter()
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the passage that this question belongs to.
     */
    public function passage()
    {
        return $this->belongsTo(Passage::class, 'passage_id');
    }

    /**
     * Get the group that this question belongs to.
     */
    public function group()
    {
        return $this->belongsTo(QuestionGroup::class, 'group_id');
    }

    /**
     * Get all of the question's instructions.
     */
    public function instructions()
    {
        return $this->morphMany(Instruction::class, 'context');
    }

    /**
     * Alias for createdBy relationship for backward compatibility.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function options()
    {
        return $this->hasMany(QuestionOption::class, 'question_id');
    }

    /**
     * Alias for options relationship for backward compatibility.
     */
    public function questionOptions()
    {
        return $this->hasMany(QuestionOption::class, 'question_id');
    }

    /**
     * Get the exam that this question belongs to.
     */
    public function exams()
    {
        return $this->belongsToMany(Exam::class, 'exam_questions', 'question_id', 'exam_id')
            ->withPivot('order_number', 'points');
    }

    /**
     * Backward-compatible convenience relation: returns the first related exam.
     * Questions are linked to exams via the exam_questions pivot (many-to-many),
     * but legacy code still references $question->exam / with('exam').
     */
    public function exam()
    {
        return $this->hasOneThrough(
            Exam::class,
            ExamQuestion::class,
            'question_id',
            'id',
            'id',
            'exam_id'
        );
    }


    public function studentAnswers()
    {
        return $this->hasMany(StudentAnswer::class, 'question_id');
    }

    /**
     * Get the images for this question.
     */
    public function images()
    {
        return $this->hasMany(QuestionImage::class, 'question_id');
    }

    /**
     * Get the essay answer for this question.
     */
    public function essayAnswer()
    {
        return $this->hasOne(EssayAnswer::class, 'question_id');
    }

    /**
     * Get the blank answer for this question.
     */
    public function blankAnswer()
    {
        return $this->hasOne(BlankAnswer::class, 'question_id');
    }

    /**
     * Get the matching pairs for this question.
     */
    public function matchingPairs()
    {
        return $this->hasMany(MatchingPair::class, 'question_id');
    }

    public function aiSuggestions()
    {
        return $this->hasMany(AIContentSuggestion::class, 'question_id');
    }

    /**
     * Get the AI-generated visualization for this question.
     */
    public function questionVisualization()
    {
        return $this->hasOne(QuestionVisualization::class, 'question_id');
    }

    /**
     * Get the stats for this question.
     */
    public function questionStats()
    {
        return $this->hasOne(QuestionStat::class, 'question_id');
    }

    /**
     * Get the difficulty index for this question.
     */
    public function getDifficultyIndexAttribute()
    {
        $stats = $this->questionStats;
        if (! $stats || $stats->total_attempts == 0) {
            return null;
        }

        return $stats->correct_answers / $stats->total_attempts;
    }

    /**
     * Get the difficulty level for this question.
     */
    public function getDifficultyLevelAttribute()
    {
        $index = $this->difficulty_index;

        if ($index === null) {
            return 'unknown';
        }

        if ($index >= 0.75) {
            return 'easy';
        } elseif ($index >= 0.40) {
            return 'medium';
        } else {
            return 'hard';
        }
    }
}
