<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class QuestionOptionResource extends JsonResource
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
            'option_text' => $this->option_text,
            'is_correct' => $this->is_correct,
            'question_id' => $this->question_id,
            'option_image' => $this->option_image,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
            'question' => $this->whenLoaded('question', function () {
                return [
                    'id' => $this->question->id,
                    'question_text' => $this->question->question_text,
                    'question_type' => $this->question->question_type,
                    'topic_id' => $this->question->topic_id,
                    'approved' => $this->question->approved,
                ];
            }),
            
            // Computed properties
            'is_correct_option' => $this->is_correct,
            'has_image' => !empty($this->option_image),
            'option_position' => $this->getOptionPosition(),
            'option_label' => $this->getOptionLabel(),
            'correctness_badge' => $this->getCorrectnessBadge(),
            
            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('question-options.index'), function () {
                return [
                    'id' => $this->id,
                    'option_text' => substr($this->option_text, 0, 50) . (strlen($this->option_text) > 50 ? '...' : ''),
                    'is_correct' => $this->is_correct,
                    'has_image' => !empty($this->option_image),
                ];
            }),
            
            'detailed' => $this->when($request->routeIs('question-options.show'), function () {
                return [
                    'full_option_text' => $this->option_text,
                    'option_image' => $this->option_image,
                    'correctness_info' => [
                        'is_correct' => $this->is_correct,
                        'badge' => $this->getCorrectnessBadge(),
                        'label' => $this->is_correct ? 'Correct Answer' : 'Incorrect Option',
                    ],
                    'question_info' => $this->whenLoaded('question'),
                    'metadata' => [
                        'created_at' => $this->created_at,
                        'updated_at' => $this->updated_at,
                        'has_image' => !empty($this->option_image),
                    ],
                ];
            }),
            
            'exam_safe' => $this->when($request->routeIs('question-options.exam'), function () {
                return [
                    'id' => $this->id,
                    'option_text' => $this->option_text,
                    'option_image' => $this->option_image,
                    'option_position' => $this->getOptionPosition(),
                    'option_label' => $this->getOptionLabel(),
                    // Note: is_correct is intentionally excluded for exam security
                ];
            }),
            
            'management' => $this->when($request->routeIs('content.question-options') || $request->routeIs('question-options.statistics'), function () {
                return [
                    'id' => $this->id,
                    'option_text' => $this->option_text,
                    'is_correct' => $this->is_correct,
                    'has_image' => !empty($this->option_image),
                    'question_type' => $this->whenLoaded('question', function () {
                        return $this->question->question_type;
                    }),
                    'correctness_badge' => $this->getCorrectnessBadge(),
                    'created_at' => $this->created_at,
                ];
            }),
            
            'validation' => $this->when($request->routeIs('question-options.validate'), function () {
                return [
                    'id' => $this->id,
                    'option_text' => $this->option_text,
                    'is_correct' => $this->is_correct,
                    'has_image' => !empty($this->option_image),
                    'validation_status' => $this->getValidationStatus(),
                    'warnings' => $this->getValidationWarnings(),
                ];
            }),
        ];
    }
    
    /**
     * Get option position based on ID order.
     *
     * @return int
     */
    private function getOptionPosition()
    {
        if (!$this->question_id) {
            return 0;
        }
        
        // Get position based on order of creation for the same question
        $position = \App\Models\QuestionOption::where('question_id', $this->question_id)
            ->where('id', '<=', $this->id)
            ->count();
            
        return $position;
    }
    
    /**
     * Get option label (A, B, C, D, etc.).
     *
     * @return string
     */
    private function getOptionLabel()
    {
        $position = $this->getOptionPosition();
        $labels = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z'];
        
        return $labels[$position - 1] ?? $position;
    }
    
    /**
     * Get correctness badge information.
     *
     * @return array
     */
    private function getCorrectnessBadge()
    {
        return [
            'is_correct' => $this->is_correct,
            'label' => $this->is_correct ? 'Correct' : 'Incorrect',
            'color' => $this->is_correct ? 'green' : 'red',
            'icon' => $this->is_correct ? '✓' : '✗',
            'css_class' => $this->is_correct ? 'badge-success' : 'badge-danger',
        ];
    }
    
    /**
     * Get validation status for the option.
     *
     * @return array
     */
    private function getValidationStatus()
    {
        $status = [
            'is_valid' => true,
            'errors' => [],
            'warnings' => [],
        ];
        
        // Check for empty option text
        if (empty(trim($this->option_text))) {
            $status['is_valid'] = false;
            $status['errors'][] = 'Option text cannot be empty';
        }
        
        // Check for extremely long option text
        if (strlen($this->option_text) > 1000) {
            $status['warnings'][] = 'Option text is very long, consider shortening it';
        }
        
        // Check if option has image but no text
        if (!empty($this->option_image) && empty(trim($this->option_text))) {
            $status['warnings'][] = 'Option has image but no text description';
        }
        
        return $status;
    }
    
    /**
     * Get validation warnings for the option.
     *
     * @return array
     */
    private function getValidationWarnings()
    {
        $warnings = [];
        
        // Check for duplicate text within the same question
        if ($this->question_id) {
            $duplicates = \App\Models\QuestionOption::where('question_id', $this->question_id)
                ->where('option_text', $this->option_text)
                ->where('id', '!=', $this->id)
                ->count();
                
            if ($duplicates > 0) {
                $warnings[] = 'Duplicate option text found in the same question';
            }
        }
        
        // Check for very short option text
        if (strlen(trim($this->option_text)) < 3) {
            $warnings[] = 'Option text is very short';
        }
        
        return $warnings;
    }
}
