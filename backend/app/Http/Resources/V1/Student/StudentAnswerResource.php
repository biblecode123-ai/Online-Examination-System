<?php

namespace App\Http\Resources\V1\Student;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentAnswerResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'attempt_id' => $this->attempt_id,
            'question_id' => $this->question_id,
            'selected_option_id' => $this->selected_option_id,
            'answer_text' => $this->answer_text,
            'is_correct' => $this->is_correct,
            'time_taken_seconds' => $this->time_taken_seconds,
            'confidence_level' => $this->confidence_level,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'attempt' => $this->whenLoaded('attempt', function () {
                return [
                    'id' => $this->attempt->id,
                    'exam_id' => $this->attempt->exam_id,
                    'score' => $this->attempt->score,
                    'status' => $this->attempt->status,
                ];
            }),

            'question' => $this->whenLoaded('question', function () {
                return [
                    'id' => $this->question->id,
                    'question_text' => $this->question->question_text,
                    'question_type' => $this->question->question_type,
                    'question_image' => $this->question->question_image,
                    'difficulty_level' => $this->question->difficulty_level,
                    'topic_id' => $this->question->topic_id,
                ];
            }),

            'exam_attempt' => $this->whenLoaded('attempt', function () {
                return [
                    'id' => $this->attempt->id,
                    'exam_id' => $this->attempt->exam_id,
                    'score' => $this->attempt->score,
                    'status' => $this->attempt->status,
                    'started_at' => $this->attempt->start_time,
                    'submitted_at' => $this->attempt->end_time,
                ];
            }),

            'is_correct_answer' => $this->is_correct,
            'is_incorrect_answer' => !$this->is_correct,
            'has_selected_option' => !empty($this->selected_option_id),
            'has_text_answer' => !empty($this->answer_text),
            'has_confidence' => !empty($this->confidence_level),
            'has_time_taken' => !empty($this->time_taken_seconds),
            'answer_type' => $this->getAnswerType(),
            'confidence_label' => $this->getConfidenceLabel(),
            'performance_indicator' => $this->getPerformanceIndicator(),
            'time_taken_formatted' => $this->when($this->time_taken_seconds, $this->formatDuration($this->time_taken_seconds)),
            'confidence_stars' => $this->when($this->confidence_level, $this->getConfidenceStars()),
        ];
    }

    private function getAnswerType()
    {
        if (!empty($this->selected_option_id)) {
            return 'multiple_choice';
        } elseif (!empty($this->answer_text)) {
            return 'text';
        } else {
            return 'unknown';
        }
    }

    private function getConfidenceLabel()
    {
        $labels = [
            1 => 'Very Low',
            2 => 'Low',
            3 => 'Medium',
            4 => 'High',
            5 => 'Very High',
        ];

        return $labels[$this->confidence_level] ?? 'Not Specified';
    }

    private function getConfidenceStars()
    {
        if (!$this->confidence_level) {
            return [];
        }

        $stars = [];
        for ($i = 1; $i <= 5; $i++) {
            $stars[] = [
                'star' => $i,
                'filled' => $i <= $this->confidence_level,
            ];
        }

        return $stars;
    }

    private function getPerformanceIndicator()
    {
        if ($this->is_correct) {
            if ($this->confidence_level >= 4) {
                return 'excellent';
            } elseif ($this->confidence_level >= 3) {
                return 'good';
            } else {
                return 'correct_but_uncertain';
            }
        } else {
            if ($this->confidence_level >= 4) {
                return 'confidently_wrong';
            } elseif ($this->confidence_level >= 2) {
                return 'incorrect';
            } else {
                return 'uncertain';
            }
        }
    }

    private function formatDuration($seconds)
    {
        if (!$seconds) {
            return '0s';
        }

        if ($seconds < 60) {
            return round($seconds) . 's';
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $minutes . 'm ' . round($remainingSeconds) . 's';
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . 'h ' . $minutes . 'm';
        }
    }
}
