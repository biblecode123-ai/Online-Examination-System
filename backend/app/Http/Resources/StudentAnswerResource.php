<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentAnswerResource extends JsonResource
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
            
            // Include relationships when loaded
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
            
            // Computed properties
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
            
            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('student-answers.index'), function () {
                return [
                    'id' => $this->id,
                    'is_correct' => $this->is_correct,
                    'answer_type' => $this->getAnswerType(),
                    'confidence_level' => $this->confidence_level,
                    'confidence_label' => $this->getConfidenceLabel(),
                    'question_preview' => $this->whenLoaded('question', function () {
                        return substr($this->question->question_text, 0, 50) . (strlen($this->question->question_text) > 50 ? '...' : '');
                    }),
                    'created_at' => $this->created_at,
                ];
            }),
            
            'detailed' => $this->when($request->routeIs('student-answers.show'), function () {
                return [
                    'answer_details' => [
                        'selected_option_id' => $this->selected_option_id,
                        'answer_text' => $this->answer_text,
                        'is_correct' => $this->is_correct,
                        'answer_type' => $this->getAnswerType(),
                    ],
                    'performance_info' => [
                        'confidence_level' => $this->confidence_level,
                        'confidence_label' => $this->getConfidenceLabel(),
                        'confidence_stars' => $this->getConfidenceStars(),
                        'time_taken_seconds' => $this->time_taken_seconds,
                        'time_taken_formatted' => $this->when($this->time_taken_seconds, $this->formatDuration($this->time_taken_seconds)),
                        'performance_indicator' => $this->getPerformanceIndicator(),
                    ],
                    'context_info' => [
                        'question_details' => $this->whenLoaded('question'),
                        'exam_attempt_details' => $this->whenLoaded('attempt'),
                    ],
                    'metadata_info' => [
                        'metadata' => $this->metadata,
                        'has_metadata' => !empty($this->metadata),
                        'metadata_count' => is_array($this->metadata) ? count($this->metadata) : 0,
                    ],
                ];
            }),
            
            'analytics' => $this->when($request->routeIs('student-answers.statistics') || $request->routeIs('student-answers.dashboard'), function () {
                return [
                    'id' => $this->id,
                    'is_correct' => $this->is_correct,
                    'answer_type' => $this->getAnswerType(),
                    'confidence_level' => $this->confidence_level,
                    'time_taken_seconds' => $this->time_taken_seconds,
                    'question_type' => $this->whenLoaded('question', function () {
                        return $this->question->question_type;
                    }),
                    'difficulty_level' => $this->whenLoaded('question', function () {
                        return $this->question->difficulty_level;
                    }),
                    'performance_metrics' => [
                        'correctness_score' => $this->is_correct ? 1 : 0,
                        'confidence_score' => $this->confidence_level ?? 0,
                        'time_efficiency' => $this->getTimeEfficiency(),
                        'performance_weight' => $this->getPerformanceWeight(),
                    ],
                    'time_analysis' => [
                        'time_taken_seconds' => $this->time_taken_seconds,
                        'is_fast_answer' => $this->isFastAnswer(),
                        'is_slow_answer' => $this->isSlowAnswer(),
                    ],
                ];
            }),
            
            'student_view' => $this->when($request->routeIs('student-answers.student'), function () {
                return [
                    'id' => $this->id,
                    'is_correct' => $this->is_correct,
                    'answer_type' => $this->getAnswerType(),
                    'confidence_level' => $this->confidence_level,
                    'confidence_label' => $this->getConfidenceLabel(),
                    'confidence_stars' => $this->getConfidenceStars(),
                    'time_taken_seconds' => $this->time_taken_seconds,
                    'time_taken_formatted' => $this->when($this->time_taken_seconds, $this->formatDuration($this->time_taken_seconds)),
                    'question_info' => $this->whenLoaded('question', function () {
                        return [
                            'id' => $this->question->id,
                            'question_text' => $this->question->question_text,
                            'question_type' => $this->question->question_type,
                            'difficulty_level' => $this->question->difficulty_level,
                        ];
                    }),
                    'performance_feedback' => [
                        'is_correct' => $this->is_correct,
                        'performance_indicator' => $this->getPerformanceIndicator(),
                        'confidence_appropriate' => $this->isConfidenceAppropriate(),
                    ],
                ];
            }),
        ];
    }
    
    /**
     * Get the type of answer provided.
     *
     * @return string
     */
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
    
    /**
     * Get human-readable confidence label.
     *
     * @return string
     */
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
    
    /**
     * Get confidence stars representation.
     *
     * @return array
     */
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
    
    /**
     * Get performance indicator based on correctness and confidence.
     *
     * @return string
     */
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
    
    /**
     * Format duration in human readable format.
     *
     * @param  int  $seconds
     * @return string
     */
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
    
    /**
     * Get time efficiency score.
     *
     * @return float
     */
    private function getTimeEfficiency()
    {
        if (!$this->time_taken_seconds) {
            return 0;
        }
        
        // Efficiency based on time taken (lower is better)
        // Normalize to 0-1 scale (assuming 300 seconds as max reasonable time)
        $maxTime = 300;
        $efficiency = max(0, 1 - ($this->time_taken_seconds / $maxTime));
        
        return round($efficiency, 2);
    }
    
    /**
     * Get performance weight for analytics.
     *
     * @return float
     */
    private function getPerformanceWeight()
    {
        $weight = 0;
        
        // Correct answers get higher weight
        if ($this->is_correct) {
            $weight += 0.6;
        }
        
        // Confidence adds to weight
        if ($this->confidence_level) {
            $weight += ($this->confidence_level / 5) * 0.3;
        }
        
        // Time efficiency adds to weight
        $weight += $this->getTimeEfficiency() * 0.1;
        
        return round($weight, 2);
    }
    
    /**
     * Check if the answer was fast (under 30 seconds).
     *
     * @return bool
     */
    private function isFastAnswer()
    {
        return $this->time_taken_seconds && $this->time_taken_seconds < 30;
    }
    
    /**
     * Check if the answer was slow (over 180 seconds).
     *
     * @return bool
     */
    private function isSlowAnswer()
    {
        return $this->time_taken_seconds && $this->time_taken_seconds > 180;
    }
    
    /**
     * Check if confidence level was appropriate for correctness.
     *
     * @return bool
     */
    private function isConfidenceAppropriate()
    {
        if (!$this->confidence_level) {
            return true; // No confidence specified, so it's neutral
        }
        
        // Correct answers should have high confidence
        if ($this->is_correct) {
            return $this->confidence_level >= 3;
        }
        
        // Incorrect answers should have lower confidence
        return $this->confidence_level <= 3;
    }
}
