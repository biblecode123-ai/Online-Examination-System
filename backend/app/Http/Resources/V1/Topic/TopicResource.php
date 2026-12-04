<?php

namespace App\Http\Resources\V1\Topic;

use Illuminate\Http\Resources\Json\JsonResource;

class TopicResource extends JsonResource
{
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
        ];
    }

    private function getDifficultyLevelLabel()
    {
        $labels = [
            'beginner' => 'Beginner',
            'intermediate' => 'Intermediate',
            'advanced' => 'Advanced',
        ];

        return $labels[$this->difficulty_level] ?? 'Not Specified';
    }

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

    private function getTopicCompleteness()
    {
        $totalFields = 8;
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
