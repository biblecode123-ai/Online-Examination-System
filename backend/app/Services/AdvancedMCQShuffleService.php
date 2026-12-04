<?php

namespace App\Services;

use App\Models\QuestionShuffleRule;
use App\Models\QuestionOption;
use Illuminate\Support\Collection;

class AdvancedMCQShuffleService
{
    /**
     * Apply advanced MCQ shuffling based on rules.
     */
    public function shuffleMultipleChoice(array $options, QuestionShuffleRule $rule, int $studentId): array
    {
        if ($rule->question->question_type !== 'multiple_choice') {
            return $options;
        }

        // Generate consistent seed for this student and question
        $seed = crc32($rule->question_id . '_' . $studentId);
        mt_srand($seed);

        $shuffledOptions = match ($rule->shuffle_strategy) {
            'random' => $this->randomShuffle($options, $rule),
            'weighted' => $this->weightedShuffle($options, $rule),
            'pattern' => $this->patternShuffle($options, $rule),
            'fixed' => $this->fixedPositionShuffle($options, $rule),
            default => $this->randomShuffle($options, $rule),
        };

        // Reset random seed
        mt_srand();

        return $shuffledOptions;
    }

    /**
     * Random shuffling with constraints.
     */
    private function randomShuffle(array $options, QuestionShuffleRule $rule): array
    {
        $constraints = $rule->position_constraints ?? [];
        $fixedPositions = $rule->fixed_positions ?? [];
        
        // Separate fixed and movable options
        $fixedOptions = [];
        $movableOptions = [];
        
        foreach ($options as $index => $option) {
            if (isset($fixedPositions[$option['id']])) {
                $fixedOptions[$fixedPositions[$option['id']]] = $option;
            } else {
                $movableOptions[] = $option;
            }
        }

        // Shuffle movable options
        shuffle($movableOptions);

        // Place shuffled options respecting constraints
        $result = [];
        $movableIndex = 0;
        
        for ($i = 0; $i < count($options); $i++) {
            if (isset($fixedOptions[$i])) {
                $result[$i] = $fixedOptions[$i];
            } else {
                // Check constraints for this position
                $validOption = $this->findValidOptionForPosition($movableOptions, $i, $constraints, $movableIndex);
                $result[$i] = $validOption;
                $movableIndex++;
            }
        }

        return $result;
    }

    /**
     * Weighted shuffling based on difficulty or other factors.
     */
    private function weightedShuffle(array $options, QuestionShuffleRule $rule): array
    {
        $weights = $rule->shuffle_weights ?? [];
        $weightedOptions = [];

        foreach ($options as $option) {
            $weight = $weights[$option['id']] ?? 1;
            for ($i = 0; $i < $weight; $i++) {
                $weightedOptions[] = $option;
            }
        }

        // Shuffle weighted options
        shuffle($weightedOptions);

        // Remove duplicates while maintaining order
        $seen = [];
        $result = [];
        
        foreach ($weightedOptions as $option) {
            if (!isset($seen[$option['id']])) {
                $seen[$option['id']] = true;
                $result[] = $option;
            }
        }

        return $result;
    }

    /**
     * Pattern-based shuffling.
     */
    private function patternShuffle(array $options, QuestionShuffleRule $rule): array
    {
        $patterns = $rule->position_patterns ?? [];
        
        if (empty($patterns)) {
            return $this->randomShuffle($options, $rule);
        }

        $result = [];
        $availableOptions = $options;

        foreach ($patterns as $position => $pattern) {
            if (isset($availableOptions[$position])) {
                $result[$position] = $this->applyPattern($availableOptions[$position], $pattern);
                unset($availableOptions[$position]);
            }
        }

        // Fill remaining positions with remaining options
        $remainingPositions = array_diff(range(0, count($options) - 1), array_keys($patterns));
        $remainingOptions = array_values($availableOptions);
        
        foreach ($remainingPositions as $index => $position) {
            if (isset($remainingOptions[$index])) {
                $result[$position] = $remainingOptions[$index];
            }
        }

        ksort($result);
        return array_values($result);
    }

    /**
     * Fixed position shuffling.
     */
    private function fixedPositionShuffle(array $options, QuestionShuffleRule $rule): array
    {
        $choicePositions = $rule->choice_positions ?? [];
        $result = [];

        foreach ($options as $option) {
            $position = $choicePositions[$option['id']] ?? null;
            if ($position !== null && $position < count($options)) {
                $result[$position] = $option;
            }
        }

        // Fill empty positions with remaining options
        $usedPositions = array_keys($result);
        $remainingOptions = array_filter($options, function($option) use ($choicePositions) {
            return !isset($choicePositions[$option['id']]);
        });

        $remainingPositions = array_diff(range(0, count($options) - 1), $usedPositions);
        $remainingOptions = array_values($remainingOptions);

        foreach ($remainingPositions as $index => $position) {
            if (isset($remainingOptions[$index])) {
                $result[$position] = $remainingOptions[$index];
            }
        }

        ksort($result);
        return array_values($result);
    }

    /**
     * Apply pattern to an option.
     */
    private function applyPattern(array $option, array $pattern): array
    {
        $result = $option;
        
        foreach ($pattern as $key => $value) {
            if (isset($result[$key])) {
                $result[$key] = $value;
            }
        }
        
        return $result;
    }

    /**
     * Find valid option for specific position based on constraints.
     */
    private function findValidOptionForPosition(array $options, int $position, array $constraints, int $startIndex): array
    {
        if (empty($constraints) || !isset($constraints[$position])) {
            return $options[$startIndex] ?? $options[0];
        }

        $positionConstraints = $constraints[$position];
        
        // Try to find an option that meets constraints
        for ($i = $startIndex; $i < count($options); $i++) {
            if ($this->optionMeetsConstraints($options[$i], $positionConstraints)) {
                return $options[$i];
            }
        }

        // Fallback to first option if none meet constraints
        return $options[$startIndex] ?? $options[0];
    }

    /**
     * Check if option meets position constraints.
     */
    private function optionMeetsConstraints(array $option, array $constraints): bool
    {
        foreach ($constraints as $constraint => $value) {
            switch ($constraint) {
                case 'is_correct':
                    if ($option['is_correct'] !== $value) {
                        return false;
                    }
                    break;
                case 'min_position':
                    if (isset($option['current_position']) && $option['current_position'] < $value) {
                        return false;
                    }
                    break;
                case 'max_position':
                    if (isset($option['current_position']) && $option['current_position'] > $value) {
                        return false;
                    }
                    break;
                case 'exclude_from_first':
                    if ($value === true && $option['current_position'] === 0) {
                        return false;
                    }
                    break;
                case 'exclude_from_last':
                    if ($value === true && $option['current_position'] === count($options) - 1) {
                        return false;
                    }
                    break;
            }
        }
        
        return true;
    }

    /**
     * Generate shuffle preview for multiple choice questions.
     */
    public function generatePreview(array $options, QuestionShuffleRule $rule, int $studentId): array
    {
        $original = $options;
        $shuffled = $this->shuffleMultipleChoice($options, $rule, $studentId);
        
        return [
            'original' => $original,
            'shuffled' => $shuffled,
            'strategy' => $rule->shuffle_strategy,
            'summary' => $this->generateShuffleSummary($original, $shuffled, $rule),
        ];
    }

    /**
     * Generate summary of shuffle changes.
     */
    private function generateShuffleSummary(array $original, array $shuffled, QuestionShuffleRule $rule): array
    {
        $changes = [];
        $correctAnswerMoved = false;
        
        foreach ($original as $index => $option) {
            $originalPosition = $index;
            $newPosition = array_search($option, $shuffled);
            
            if ($originalPosition !== $newPosition) {
                $changes[] = [
                    'option_id' => $option['id'],
                    'option_text' => substr($option['option_text'], 0, 50) . '...',
                    'from_position' => $originalPosition,
                    'to_position' => $newPosition,
                    'is_correct' => $option['is_correct'],
                ];
                
                if ($option['is_correct']) {
                    $correctAnswerMoved = true;
                }
            }
        }

        return [
            'total_changes' => count($changes),
            'correct_answer_moved' => $correctAnswerMoved,
            'changes' => $changes,
            'strategy_used' => $rule->shuffle_strategy,
            'has_fixed_positions' => !empty($rule->fixed_positions),
            'has_constraints' => !empty($rule->position_constraints),
        ];
    }

    /**
     * Validate shuffle configuration for MCQ.
     */
    public function validateMCQShuffleConfig(QuestionShuffleRule $rule): array
    {
        $errors = [];
        
        if ($rule->question->question_type !== 'multiple_choice') {
            $errors[] = 'Advanced shuffling is only available for multiple choice questions';
        }

        // Validate choice positions
        if (!empty($rule->choice_positions)) {
            $optionIds = $rule->question->options->pluck('id')->toArray();
            $maxPosition = count($optionIds) - 1;
            
            foreach ($rule->choice_positions as $optionId => $position) {
                if (!in_array($optionId, $optionIds)) {
                    $errors[] = "Option ID {$optionId} does not belong to this question";
                }
                
                if ($position < 0 || $position > $maxPosition) {
                    $errors[] = "Position {$position} for option {$optionId} is out of range (0-{$maxPosition})";
                }
            }
        }

        // Validate fixed positions don't conflict
        if (!empty($rule->fixed_positions)) {
            $usedPositions = array_values($rule->fixed_positions);
            $duplicatePositions = array_diff_assoc($usedPositions, array_unique($usedPositions));
            
            if (!empty($duplicatePositions)) {
                $errors[] = 'Duplicate positions detected in fixed positions: ' . implode(', ', $duplicatePositions);
            }
        }

        // Validate weights
        if (!empty($rule->shuffle_weights)) {
            foreach ($rule->shuffle_weights as $optionId => $weight) {
                if (!is_numeric($weight) || $weight < 1) {
                    $errors[] = "Weight for option {$optionId} must be a positive number";
                }
            }
        }

        return $errors;
    }

    /**
     * Get available shuffle strategies for MCQ.
     */
    public function getAvailableStrategies(): array
    {
        return [
            'random' => [
                'name' => 'Random Shuffle',
                'description' => 'Completely random shuffling with optional constraints',
                'features' => ['position_constraints', 'fixed_positions', 'option_groups'],
            ],
            'weighted' => [
                'name' => 'Weighted Shuffle',
                'description' => 'Shuffle based on assigned weights',
                'features' => ['shuffle_weights', 'position_constraints'],
            ],
            'pattern' => [
                'name' => 'Pattern Shuffle',
                'description' => 'Apply specific patterns to positions',
                'features' => ['position_patterns', 'position_constraints'],
            ],
            'fixed' => [
                'name' => 'Fixed Positions',
                'description' => 'Place specific options in exact positions',
                'features' => ['choice_positions'],
            ],
        ];
    }

    /**
     * Generate optimal shuffle strategy based on question characteristics.
     */
    public function suggestOptimalStrategy(QuestionShuffleRule $rule): string
    {
        $optionCount = $rule->question->options->count();
        $hasCorrectAnswer = $rule->question->options->where('is_correct', true)->isNotEmpty();
        
        // For questions with many options, use weighted shuffle
        if ($optionCount > 4) {
            return 'weighted';
        }
        
        // For questions with specific constraints, use pattern shuffle
        if (!empty($rule->position_constraints)) {
            return 'pattern';
        }
        
        // For questions requiring exact positioning, use fixed
        if (!empty($rule->choice_positions)) {
            return 'fixed';
        }
        
        // Default to random
        return 'random';
    }
}
