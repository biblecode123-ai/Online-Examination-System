<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\QuestionShuffleRule
 *
 * @property int $id
 * @property int $exam_id
 * @property int $question_id
 * @property bool $shuffle_options
 * @property array|null $option_groups
 * @property bool $keep_correct_position
 * @property string|null $shuffle_notes
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam $exam
 * @property-read \App\Models\Question $question
 * @property-read \App\Models\User $creator
 * @method static \Database\Factories\QuestionShuffleRuleFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule query()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereKeepCorrectPosition($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereOptionGroups($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereShuffleNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereShuffleOptions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionShuffleRule whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class QuestionShuffleRule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'exam_id',
        'question_id',
        'shuffle_options',
        'option_groups',
        'keep_correct_position',
        'shuffle_notes',
        'choice_positions',
        'position_constraints',
        'shuffle_strategy',
        'shuffle_weights',
        'position_patterns',
        'preserve_relative_order',
        'fixed_positions',
        'enable_adaptive_shuffling',
        'adaptive_rules',
        'created_by',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'question_id' => 'integer',
        'shuffle_options' => 'boolean',
        'option_groups' => 'array',
        'keep_correct_position' => 'boolean',
        'choice_positions' => 'array',
        'position_constraints' => 'array',
        'shuffle_strategy' => 'string',
        'shuffle_weights' => 'array',
        'position_patterns' => 'array',
        'preserve_relative_order' => 'boolean',
        'fixed_positions' => 'array',
        'enable_adaptive_shuffling' => 'boolean',
        'adaptive_rules' => 'array',
        'created_by' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the exam that owns the shuffle rule.
     */
    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    /**
     * Get the question that owns the shuffle rule.
     */
    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    /**
     * Get the user who created the shuffle rule.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the exam shuffle settings for this rule.
     */
    public function examShuffleSettings()
    {
        return $this->belongsTo(ExamShuffleSettings::class, 'exam_id', 'exam_id');
    }

    /**
     * Check if this rule overrides exam-level settings.
     */
    public function isOverride(): bool
    {
        return $this->examShuffleSettings && 
               $this->examShuffleSettings->shouldShuffleQuestion($this->question_id);
    }

    /**
     * Get effective shuffle settings for this question.
     */
    public function getEffectiveSettings(): array
    {
        if ($this->examShuffleSettings) {
            return $this->examShuffleSettings->getQuestionShuffleSettings($this->question_id);
        }

        return [
            'shuffle_options' => $this->shuffle_options,
            'option_groups' => $this->option_groups ?? [],
            'keep_correct_position' => $this->keep_correct_position,
        ];
    }

    /**
     * Add an option group.
     */
    public function addOptionGroup(string $groupName, array $optionIds): bool
    {
        $groups = $this->option_groups ?? [];
        $groups[$groupName] = $optionIds;
        
        return $this->update(['option_groups' => $groups]);
    }

    /**
     * Remove an option group.
     */
    public function removeOptionGroup(string $groupName): bool
    {
        $groups = $this->option_groups ?? [];
        unset($groups[$groupName]);
        
        return $this->update(['option_groups' => $groups]);
    }

    /**
     * Get all option IDs in groups.
     */
    public function getGroupedOptionIds(): array
    {
        $groupedIds = [];
        
        foreach ($this->option_groups ?? [] as $group) {
            $groupedIds = array_merge($groupedIds, $group);
        }
        
        return array_unique($groupedIds);
    }

    /**
     * Validate the shuffle rule.
     */
    public function validate(): array
    {
        $errors = [];

        // Validate option groups exist in the question
        if (!empty($this->option_groups)) {
            $questionOptionIds = $this->question->options->pluck('id')->toArray();
            $groupedOptionIds = $this->getGroupedOptionIds();
            $invalidOptions = array_diff($groupedOptionIds, $questionOptionIds);
            
            if (!empty($invalidOptions)) {
                $errors['option_groups'] = 'Invalid option IDs in groups: ' . implode(', ', $invalidOptions);
            }
        }

        return $errors;
    }

    /**
     * Get a summary of the shuffle rule.
     */
    public function getSummaryAttribute(): string
    {
        $parts = [];

        if ($this->shuffle_options) {
            $parts[] = 'Options shuffled';
        } else {
            $parts[] = 'Options not shuffled';
        }

        if ($this->keep_correct_position) {
            $parts[] = 'Correct answer position fixed';
        }

        if (!empty($this->option_groups)) {
            $groupCount = count($this->option_groups);
            $parts[] = "{$groupCount} option groups";
        }

        return implode(', ', $parts);
    }

    /**
     * Enable option shuffling for this question.
     */
    public function enableShuffling(): bool
    {
        return $this->update(['shuffle_options' => true]);
    }

    /**
     * Disable option shuffling for this question.
     */
    public function disableShuffling(): bool
    {
        return $this->update(['shuffle_options' => false]);
    }

    /**
     * Enable correct position keeping.
     */
    public function enableKeepCorrectPosition(): bool
    {
        return $this->update(['keep_correct_position' => true]);
    }

    /**
     * Disable correct position keeping.
     */
    public function disableKeepCorrectPosition(): bool
    {
        return $this->update(['keep_correct_position' => false]);
    }

    /**
     * Set choice positions for exact positioning.
     */
    public function setChoicePositions(array $positions): bool
    {
        return $this->update(['choice_positions' => $positions]);
    }

    /**
     * Set position constraints.
     */
    public function setPositionConstraints(array $constraints): bool
    {
        return $this->update(['position_constraints' => $constraints]);
    }

    /**
     * Set shuffle strategy.
     */
    public function setShuffleStrategy(string $strategy): bool
    {
        return $this->update(['shuffle_strategy' => $strategy]);
    }

    /**
     * Set shuffle weights.
     */
    public function setShuffleWeights(array $weights): bool
    {
        return $this->update(['shuffle_weights' => $weights]);
    }

    /**
     * Set fixed positions.
     */
    public function setFixedPositions(array $positions): bool
    {
        return $this->update(['fixed_positions' => $positions]);
    }

    /**
     * Check if this is an MCQ question.
     */
    public function isMultipleChoice(): bool
    {
        return $this->question && $this->question->question_type === 'multiple_choice';
    }

    /**
     * Get advanced shuffle settings for MCQ.
     */
    public function getAdvancedShuffleSettings(): array
    {
        if (!$this->isMultipleChoice()) {
            return [];
        }

        return [
            'strategy' => $this->shuffle_strategy ?? 'random',
            'choice_positions' => $this->choice_positions ?? [],
            'position_constraints' => $this->position_constraints ?? [],
            'shuffle_weights' => $this->shuffle_weights ?? [],
            'position_patterns' => $this->position_patterns ?? [],
            'preserve_relative_order' => $this->preserve_relative_order ?? false,
            'fixed_positions' => $this->fixed_positions ?? [],
            'enable_adaptive_shuffling' => $this->enable_adaptive_shuffling ?? false,
            'adaptive_rules' => $this->adaptive_rules ?? [],
        ];
    }

    /**
     * Apply advanced MCQ shuffling.
     */
    public function applyAdvancedShuffling(array $options, int $studentId): array
    {
        if (!$this->isMultipleChoice()) {
            return $options;
        }

        $service = new \App\Services\AdvancedMCQShuffleService();
        return $service->shuffleMultipleChoice($options, $this, $studentId);
    }

    /**
     * Generate shuffle preview.
     */
    public function generateShufflePreview(int $studentId): array
    {
        if (!$this->isMultipleChoice()) {
            return [
                'original' => [],
                'shuffled' => [],
                'message' => 'Preview only available for multiple choice questions',
            ];
        }

        $options = $this->question->options->map(function ($option) {
            return [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'is_correct' => $option->is_correct,
            ];
        })->toArray();

        $service = new \App\Services\AdvancedMCQShuffleService();
        return $service->generatePreview($options, $this, $studentId);
    }

    /**
     * Validate advanced MCQ configuration.
     */
    public function validateAdvancedConfig(): array
    {
        if (!$this->isMultipleChoice()) {
            return ['Advanced shuffling is only available for multiple choice questions'];
        }

        $service = new \App\Services\AdvancedMCQShuffleService();
        return $service->validateMCQShuffleConfig($this);
    }

    /**
     * Get suggested optimal strategy.
     */
    public function getSuggestedStrategy(): string
    {
        if (!$this->isMultipleChoice()) {
            return 'random';
        }

        $service = new \App\Services\AdvancedMCQShuffleService();
        return $service->suggestOptimalStrategy($this);
    }

    /**
     * Check if advanced shuffling is configured.
     */
    public function hasAdvancedConfiguration(): bool
    {
        return $this->isMultipleChoice() && (
            !empty($this->choice_positions) ||
            !empty($this->position_constraints) ||
            !empty($this->shuffle_weights) ||
            !empty($this->position_patterns) ||
            !empty($this->fixed_positions) ||
            $this->enable_adaptive_shuffling ||
            $this->shuffle_strategy !== 'random'
        );
    }

    /**
     * Get configuration summary.
     */
    public function getConfigurationSummary(): string
    {
        if (!$this->isMultipleChoice()) {
            return 'Basic shuffling';
        }

        $parts = [];

        if ($this->shuffle_strategy !== 'random') {
            $parts[] = ucfirst($this->shuffle_strategy) . ' strategy';
        }

        if (!empty($this->choice_positions)) {
            $parts[] = count($this->choice_positions) . ' fixed positions';
        }

        if (!empty($this->position_constraints)) {
            $parts[] = 'Position constraints';
        }

        if (!empty($this->shuffle_weights)) {
            $parts[] = 'Weighted shuffling';
        }

        if (!empty($this->fixed_positions)) {
            $parts[] = 'Fixed positions';
        }

        if ($this->enable_adaptive_shuffling) {
            $parts[] = 'Adaptive shuffling';
        }

        return empty($parts) ? 'Basic shuffling' : implode(', ', $parts);
    }
}
