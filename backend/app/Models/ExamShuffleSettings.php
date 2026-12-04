<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\ExamShuffleSettings
 *
 * @property int $id
 * @property int $exam_id
 * @property bool $shuffle_questions
 * @property bool $shuffle_options
 * @property string $shuffle_type
 * @property array|null $shuffle_specific_questions
 * @property bool $enabled
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam $exam
 * @property-read \App\Models\User $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\QuestionShuffleRule> $questionRules
 * @property-read int|null $question_rules_count
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings enabled()
 * @method static \Database\Factories\ExamShuffleSettingsFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings query()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereShuffleOptions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereShuffleQuestions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereShuffleSpecificQuestions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereShuffleType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamShuffleSettings whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ExamShuffleSettings extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'exam_id',
        'shuffle_questions',
        'shuffle_options',
        'shuffle_type',
        'shuffle_specific_questions',
        'enabled',
        'created_by',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'shuffle_specific_questions' => 'array',
        'enabled' => 'boolean',
        'created_by' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the exam that owns the shuffle settings.
     */
    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    /**
     * Get the user who created the shuffle settings.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the question shuffle rules for this exam.
     */
    public function questionRules()
    {
        return $this->hasMany(QuestionShuffleRule::class, 'exam_id', 'exam_id');
    }

    /**
     * Scope to get only enabled settings.
     */
    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    /**
     * Check if shuffling is active for this exam.
     */
    public function isActive(): bool
    {
        return $this->enabled && (
            $this->shuffle_questions || 
            $this->shuffle_options || 
            $this->shuffle_type !== 'none'
        );
    }

    /**
     * Check if specific questions should be shuffled.
     */
    public function shouldShuffleSpecificQuestions(): bool
    {
        return $this->shuffle_type === 'specific' && 
               !empty($this->shuffle_specific_questions);
    }

    /**
     * Get the list of question IDs that should be shuffled.
     */
    public function getShuffledQuestionIds(): array
    {
        if ($this->shuffle_type === 'all') {
            return $this->exam->questions->pluck('id')->toArray();
        }
        
        if ($this->shuffle_type === 'specific') {
            return $this->shuffle_specific_questions ?? [];
        }
        
        return [];
    }

    /**
     * Check if a specific question should be shuffled.
     */
    public function shouldShuffleQuestion(int $questionId): bool
    {
        if (!$this->isActive()) {
            return false;
        }

        if ($this->shuffle_type === 'all') {
            return $this->shuffle_questions;
        }

        if ($this->shuffle_type === 'specific') {
            return in_array($questionId, $this->shuffle_specific_questions ?? []) && $this->shuffle_questions;
        }

        return false;
    }

    /**
     * Get shuffle settings for a specific question.
     */
    public function getQuestionShuffleSettings(int $questionId): array
    {
        $rule = $this->questionRules->where('question_id', $questionId)->first();
        
        if ($rule) {
            return [
                'shuffle_options' => $rule->shuffle_options,
                'option_groups' => $rule->option_groups ?? [],
                'keep_correct_position' => $rule->keep_correct_position,
            ];
        }

        return [
            'shuffle_options' => $this->shouldShuffleQuestion($questionId) ? $this->shuffle_options : false,
            'option_groups' => [],
            'keep_correct_position' => false,
        ];
    }

    /**
     * Validate shuffle settings.
     */
    public function validate(): array
    {
        $errors = [];

        if ($this->shuffle_type === 'specific' && empty($this->shuffle_specific_questions)) {
            $errors['shuffle_specific_questions'] = 'Specific questions must be selected when shuffle type is "specific"';
        }

        if ($this->shuffle_type === 'specific' && !empty($this->shuffle_specific_questions)) {
            // Validate that all specified questions exist in the exam
            $examQuestionIds = $this->exam->questions->pluck('id')->toArray();
            $invalidQuestions = array_diff($this->shuffle_specific_questions, $examQuestionIds);
            
            if (!empty($invalidQuestions)) {
                $errors['shuffle_specific_questions'] = 'Invalid question IDs: ' . implode(', ', $invalidQuestions);
            }
        }

        return $errors;
    }

    /**
     * Get shuffle summary for display.
     */
    public function getSummaryAttribute(): string
    {
        if (!$this->isActive()) {
            return 'No shuffling enabled';
        }

        $parts = [];

        if ($this->shuffle_questions) {
            if ($this->shuffle_type === 'all') {
                $parts[] = 'All questions shuffled';
            } elseif ($this->shuffle_type === 'specific') {
                $count = count($this->shuffle_specific_questions ?? []);
                $parts[] = "{$count} specific questions shuffled";
            }
        }

        if ($this->shuffle_options) {
            if ($this->shuffle_type === 'all') {
                $parts[] = 'All options shuffled';
            } elseif ($this->shuffle_type === 'specific') {
                $parts[] = 'Options for specific questions shuffled';
            }
        }

        return implode(', ', $parts);
    }

    /**
     * Enable shuffling for this exam.
     */
    public function enable(): bool
    {
        return $this->update(['enabled' => true]);
    }

    /**
     * Disable shuffling for this exam.
     */
    public function disable(): bool
    {
        return $this->update(['enabled' => false]);
    }

    /**
     * Apply shuffle settings to exam questions.
     */
    public function applyToQuestions(array $questions, int $studentId): array
    {
        if (!$this->isActive()) {
            return $questions;
        }

        // Generate a consistent seed for this student and exam
        $seed = crc32($this->exam_id . '_' . $studentId);
        mt_srand($seed);

        $shuffledQuestions = $questions;

        // Shuffle questions if enabled
        if ($this->shuffle_questions) {
            if ($this->shuffle_type === 'all') {
                shuffle($shuffledQuestions);
            } elseif ($this->shuffle_type === 'specific') {
                $shuffledQuestions = $this->shuffleSpecificQuestionsInArray($shuffledQuestions);
            }
        }

        // Shuffle options for each question if needed
        foreach ($shuffledQuestions as &$question) {
            if (isset($question['options'])) {
                $questionSettings = $this->getQuestionShuffleSettings($question['id']);
                
                if ($questionSettings['shuffle_options']) {
                    $question['options'] = $this->shuffleQuestionOptions(
                        $question['options'],
                        $questionSettings
                    );
                }
            }
        }

        // Reset random seed
        mt_srand();

        return $shuffledQuestions;
    }

    /**
     * Shuffle specific questions in an array.
     */
    private function shuffleSpecificQuestionsInArray(array $questions): array
    {
        $specificIds = $this->shuffle_specific_questions ?? [];
        $specificQuestions = [];
        $otherQuestions = [];

        foreach ($questions as $question) {
            if (in_array($question['id'], $specificIds)) {
                $specificQuestions[] = $question;
            } else {
                $otherQuestions[] = $question;
            }
        }

        shuffle($specificQuestions);

        // Merge back maintaining original positions for non-shuffled questions
        $result = [];
        $specificIndex = 0;
        $otherIndex = 0;

        foreach ($questions as $question) {
            if (in_array($question['id'], $specificIds)) {
                $result[] = $specificQuestions[$specificIndex++] ?? $question;
            } else {
                $result[] = $otherQuestions[$otherIndex++] ?? $question;
            }
        }

        return $result;
    }

    /**
     * Shuffle question options with grouping support.
     */
    private function shuffleQuestionOptions(array $options, array $settings): array
    {
        if (empty($settings['option_groups'])) {
            // Simple shuffle
            if (!$settings['keep_correct_position']) {
                shuffle($options);
            }
            return $options;
        }

        // Group-based shuffling
        $groups = $settings['option_groups'];
        $groupedOptions = [];
        $ungroupedOptions = [];

        foreach ($options as $option) {
            $groupId = null;
            foreach ($groups as $groupId => $groupOptionIds) {
                if (in_array($option['id'], $groupOptionIds)) {
                    $groupId = $groupId;
                    break;
                }
            }

            if ($groupId !== null) {
                if (!isset($groupedOptions[$groupId])) {
                    $groupedOptions[$groupId] = [];
                }
                $groupedOptions[$groupId][] = $option;
            } else {
                $ungroupedOptions[] = $option;
            }
        }

        // Shuffle each group
        foreach ($groupedOptions as &$group) {
            if (!$settings['keep_correct_position']) {
                shuffle($group);
            }
        }

        // Shuffle ungrouped options
        if (!$settings['keep_correct_position']) {
            shuffle($ungroupedOptions);
        }

        // Merge back maintaining group order
        $result = [];
        
        // Add grouped options first
        foreach ($groupedOptions as $group) {
            $result = array_merge($result, $group);
        }
        
        // Add ungrouped options
        $result = array_merge($result, $ungroupedOptions);

        return $result;
    }
}
