<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TopicResource extends JsonResource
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
            'topic_name' => $this->topic_name,
            'description' => $this->description,
            'difficulty_level' => $this->difficulty_level,
            'estimated_hours' => $this->estimated_hours,
            'prerequisites' => $this->prerequisites,
            'learning_objectives' => $this->learning_objectives,
            'tags' => $this->tags,
            'is_active' => $this->is_active,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
            'questions' => $this->whenLoaded('questions', function () {
                return $this->questions->map(function ($question) {
                    return [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'difficulty_level' => $question->difficulty_level,
                        'approved' => $question->approved,
                        'created_at' => $question->created_at,
                    ];
                });
            }),
            
            // Computed properties
            'has_description' => !empty($this->description),
            'has_difficulty_level' => !empty($this->difficulty_level),
            'has_estimated_hours' => !empty($this->estimated_hours),
            'has_prerequisites' => !empty($this->prerequisites),
            'has_learning_objectives' => !empty($this->learning_objectives),
            'has_tags' => !empty($this->tags),
            'is_active_status' => $this->is_active,
            'difficulty_level_label' => $this->getDifficultyLevelLabel(),
            'estimated_hours_formatted' => $this->getEstimatedHoursFormatted(),
            'description_preview' => $this->getDescriptionPreview(),
            'tag_count' => is_array($this->tags) ? count($this->tags) : 0,
            'prerequisite_count' => is_array($this->prerequisites) ? count($this->prerequisites) : 0,
            'learning_objective_count' => is_array($this->learning_objectives) ? count($this->learning_objectives) : 0,
            'topic_completeness' => $this->getTopicCompleteness(),
            'topic_summary' => $this->getTopicSummary(),
            
            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('topics.index'), function () {
                return [
                    'id' => $this->id,
                    'topic_name' => $this->topic_name,
                    'difficulty_level' => $this->difficulty_level,
                    'difficulty_level_label' => $this->getDifficultyLevelLabel(),
                    'description_preview' => $this->getDescriptionPreview(),
                    'estimated_hours' => $this->estimated_hours,
                    'is_active' => $this->is_active,
                    'tag_count' => $this->tag_count,
                    'topic_completeness' => $this->getTopicCompleteness(),
                    'created_at' => $this->created_at,
                ];
            }),
            
            'detailed' => $this->when($request->routeIs('topics.show'), function () {
                return [
                    'basic_info' => [
                        'id' => $this->id,
                        'topic_name' => $this->topic_name,
                        'description' => $this->description,
                        'description_preview' => $this->getDescriptionPreview(),
                        'has_description' => !empty($this->description),
                    ],
                    'learning_info' => [
                        'difficulty_level' => $this->difficulty_level,
                        'difficulty_level_label' => $this->getDifficultyLevelLabel(),
                        'estimated_hours' => $this->estimated_hours,
                        'estimated_hours_formatted' => $this->getEstimatedHoursFormatted(),
                        'prerequisites' => $this->prerequisites,
                        'prerequisite_count' => $this->prerequisite_count,
                        'learning_objectives' => $this->learning_objectives,
                        'learning_objective_count' => $this->learning_objective_count,
                    ],
                    'categorization' => [
                        'tags' => $this->tags,
                        'tag_count' => $this->tag_count,
                    ],
                    'status_info' => [
                        'is_active' => $this->is_active,
                        'status_label' => $this->is_active ? 'Active' : 'Inactive',
                        'topic_completeness' => $this->getTopicCompleteness(),
                    ],
                    'content_stats' => [
                        'questions_count' => $this->whenLoaded('questions', function () {
                            return $this->questions->count();
                        }),
                    ],
                    'context_info' => [
                        'created_at' => $this->created_at,
                        'updated_at' => $this->updated_at,
                        'days_since_creation' => $this->created_at->diffInDays(now()),
                    ],
                    'metadata_info' => [
                        'metadata' => $this->metadata,
                        'has_metadata' => !empty($this->metadata),
                        'metadata_count' => is_array($this->metadata) ? count($this->metadata) : 0,
                    ],
                ];
            }),
            
            'analytics' => $this->when($request->routeIs('topics.statistics') || $request->routeIs('topics.dashboard'), function () {
                return [
                    'id' => $this->id,
                    'topic_name' => $this->topic_name,
                    'difficulty_level' => $this->difficulty_level,
                    'difficulty_level_label' => $this->getDifficultyLevelLabel(),
                    'is_active' => $this->is_active,
                    'analytics_data' => [
                        'has_description' => !empty($this->description),
                        'has_difficulty_level' => !empty($this->difficulty_level),
                        'has_estimated_hours' => !empty($this->estimated_hours),
                        'has_prerequisites' => !empty($this->prerequisites),
                        'has_learning_objectives' => !empty($this->learning_objectives),
                        'has_tags' => !empty($this->tags),
                        'tag_count' => $this->tag_count,
                        'prerequisite_count' => $this->prerequisite_count,
                        'learning_objective_count' => $this->learning_objective_count,
                        'topic_completeness' => $this->getTopicCompleteness(),
                        'estimated_completion_time' => $this->estimated_hours ?? 0,
                    ],
                    'content_analytics' => [
                        'questions_count' => $this->whenLoaded('questions', function () {
                            return $this->questions->count();
                        }),
                        'total_content_items' => $this->whenLoaded('questions', function () {
                            return $this->questions->count();
                        }),
                    ],
                    'timing_data' => [
                        'created_at' => $this->created_at,
                        'updated_at' => $this->updated_at,
                        'days_since_creation' => $this->created_at->diffInDays(now()),
                        'last_updated_days' => $this->updated_at->diffInDays(now()),
                    ],
                ];
            }),
            
            'with_counts' => $this->when($request->routeIs('topics.get-with-questions-count') || $request->routeIs('topics.index'), function () {
                return [
                    'id' => $this->id,
                    'topic_name' => $this->topic_name,
                    'difficulty_level' => $this->difficulty_level,
                    'difficulty_level_label' => $this->getDifficultyLevelLabel(),
                    'is_active' => $this->is_active,
                    'questions_count' => $this->questions_count ?? ($this->relationLoaded('questions') ? $this->questions->count() : 0),
                    'content_counts' => [
                        'questions_count' => $this->questions_count ?? ($this->relationLoaded('questions') ? $this->questions->count() : 0),
                        'total_content_items' => ($this->questions_count ?? ($this->relationLoaded('questions') ? $this->questions->count() : 0)),
                    ],
                    'estimated_hours' => $this->estimated_hours,
                    'tag_count' => $this->tag_count,
                    'topic_completeness' => $this->getTopicCompleteness(),
                ];
            }),
        ];
    }
    
    /**
     * Get difficulty level label.
     *
     * @return string
     */
    private function getDifficultyLevelLabel()
    {
        $labels = [
            'beginner' => 'Beginner',
            'intermediate' => 'Intermediate',
            'advanced' => 'Advanced',
        ];
        
        return $labels[$this->difficulty_level] ?? 'Not Specified';
    }
    
    /**
     * Get formatted estimated hours.
     *
     * @return string
     */
    private function getEstimatedHoursFormatted()
    {
        if (!$this->estimated_hours) {
            return 'Not specified';
        }
        
        if ($this->estimated_hours == 1) {
            return '1 hour';
        } else {
            return $this->estimated_hours . ' hours';
        }
    }
    
    /**
     * Get description preview.
     *
     * @return string
     */
    private function getDescriptionPreview()
    {
        if (!$this->description) {
            return 'No description available';
        }
        
        $preview = substr($this->description, 0, 150);
        if (strlen($this->description) > 150) {
            $preview .= '...';
        }
        
        return $preview;
    }
    
    /**
     * Calculate topic completeness percentage.
     *
     * @return float
     */
    private function getTopicCompleteness()
    {
        $totalFields = 8; // Total configurable fields
        $filledFields = 0;
        
        if (!empty($this->description)) $filledFields++;
        if (!empty($this->difficulty_level)) $filledFields++;
        if (!empty($this->estimated_hours)) $filledFields++;
        if (!empty($this->prerequisites)) $filledFields++;
        if (!empty($this->learning_objectives)) $filledFields++;
        if (!empty($this->tags)) $filledFields++;
        if ($this->is_active) $filledFields++;
        if (!empty($this->metadata)) $filledFields++;
        
        return round(($filledFields / $totalFields) * 100, 2);
    }
    
    /**
     * Get topic summary.
     *
     * @return array
     */
    private function getTopicSummary()
    {
        return [
            'topic_name' => $this->topic_name,
            'difficulty_level' => $this->getDifficultyLevelLabel(),
            'estimated_hours' => $this->getEstimatedHoursFormatted(),
            'tag_count' => $this->tag_count,
            'completeness' => $this->getTopicCompleteness() . '%',
            'is_active' => $this->is_active ? 'Active' : 'Inactive',
        ];
    }
}
