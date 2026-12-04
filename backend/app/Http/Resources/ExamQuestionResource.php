<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamQuestionResource extends JsonResource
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
            'exam_id' => $this->exam_id,
            'question_id' => $this->question_id,
            'order_number' => $this->order_number,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
            'exam' => $this->whenLoaded('exam', function () {
                return [
                    'id' => $this->exam->id,
                    'exam_title' => $this->exam->exam_title,
                    'total_time' => $this->exam->total_time,
                    'category_id' => $this->exam->category_id,
                    'created_by' => $this->exam->created_by,
                ];
            }),
            
            'question' => $this->whenLoaded('question', function () {
                return [
                    'id' => $this->question->id,
                    'question_text' => $this->question->question_text,
                    'question_type' => $this->question->question_type,
                    'question_image' => $this->question->question_image,
                    'difficulty_level' => $this->question->difficulty_level,
                    'created_by' => $this->question->created_by,
                    'approved' => $this->question->approved,
                    'topic_id' => $this->question->topic_id,
                ];
            }),
            
            'question_options' => $this->whenLoaded('question.questionOptions', function () {
                return $this->question->questionOptions->map(function ($option) {
                    return [
                        'id' => $option->id,
                        'option_text' => $option->option_text,
                        'option_image' => $option->option_image,
                        'is_correct' => $option->is_correct,
                    ];
                });
            }),
            
            'question_topic' => $this->whenLoaded('question.topic', function () {
                return $this->question->topic ? [
                    'id' => $this->question->topic->id,
                    'subject' => $this->question->topic->subject,
                    'topic_name' => $this->question->topic->topic_name,
                    'description' => $this->question->topic->description,
                ] : null;
            }),
            
            'exam_category' => $this->whenLoaded('exam.category', function () {
                return $this->exam->category ? [
                    'id' => $this->exam->category->id,
                    'name' => $this->exam->category->name,
                    'description' => $this->exam->category->description,
                ] : null;
            }),
            
            // Computed properties
            'is_first_question' => $this->order_number === 1,
            'is_last_question' => $this->when($this->exam_id, function () {
                $totalQuestions = \App\Models\ExamQuestion::where('exam_id', $this->exam_id)->count();
                return $this->order_number === $totalQuestions;
            }),
            'question_position' => $this->when($this->order_number, 
                "Question {$this->order_number}"
            ),
            'has_options' => $this->whenLoaded('question.questionOptions', function () {
                return $this->question->questionOptions->isNotEmpty();
            }),
            'has_image' => $this->whenLoaded('question', function () {
                return !empty($this->question->question_image);
            }),
            'correct_option_count' => $this->whenLoaded('question.questionOptions', function () {
                return $this->question->questionOptions->where('is_correct', true)->count();
            }),
            'total_option_count' => $this->whenLoaded('question.questionOptions', function () {
                return $this->question->questionOptions->count();
            }),
            'question_type_label' => $this->whenLoaded('question', function () {
                return $this->getQuestionTypeLabel($this->question->question_type);
            }),
            'difficulty_label' => $this->whenLoaded('question', function () {
                return $this->getDifficultyLabel($this->question->difficulty_level);
            }),
            'points_earned' => $this->whenLoaded('question', function () {
                return $this->points ?? 1;
            }),
            'is_approved' => $this->whenLoaded('question', function () {
                return $this->question->approved;
            }),
            
            // Additional metadata for different contexts
            'exam_summary' => $this->when($request->routeIs('exam-questions.exam'), function () {
                return [
                    'exam_id' => $this->exam_id,
                    'exam_title' => $this->exam->exam_title ?? 'Unknown Exam',
                    'question_order' => $this->order_number,
                    'total_questions' => \App\Models\ExamQuestion::where('exam_id', $this->exam_id)->count(),
                ];
            }),
            
            'question_summary' => $this->when($request->routeIs('exam-questions.show'), function () {
                return [
                    'question_id' => $this->question_id,
                    'question_type' => $this->question->question_type ?? 'unknown',
                    'difficulty' => $this->question->difficulty_level ?? 'medium',
                    'has_options' => $this->whenLoaded('question.questionOptions', function () {
                        return $this->question->questionOptions->isNotEmpty();
                    }),
                    'topic' => $this->whenLoaded('question.topic', function () {
                        return $this->question->topic->topic_name;
                    }),
                ];
            }),
            
            'exam_ready' => $this->when($request->routeIs('exam-questions.exam') || $request->routeIs('exam-questions.details'), function () {
                return [
                    'id' => $this->id,
                    'order_number' => $this->order_number,
                    'question' => $this->whenLoaded('question', function () {
                        return [
                            'id' => $this->question->id,
                            'question_text' => $this->question->question_text,
                            'question_image' => $this->question->question_image,
                            'question_type' => $this->question->question_type,
                            'difficulty_level' => $this->question->difficulty_level,
                        ];
                    }),
                    'options' => $this->whenLoaded('question.questionOptions', function () {
                        return $this->question->questionOptions->map(function ($option) {
                            return [
                                'id' => $option->id,
                                'option_text' => $option->option_text,
                                'option_image' => $option->option_image,
                                // Don't include is_correct for exam questions
                            ];
                        });
                    }),
                    'points' => $this->points ?? 1,
                    'position_info' => [
                        'order' => $this->order_number,
                        'label' => "Question {$this->order_number}",
                        'is_first' => $this->order_number === 1,
                    ],
                ];
            }),
            
            'management' => $this->when($request->routeIs('content.exam-questions') || $request->routeIs('exam-questions.statistics'), function () {
                return [
                    'id' => $this->id,
                    'order_number' => $this->order_number,
                    'question_info' => $this->whenLoaded('question', function () {
                        return [
                            'id' => $this->question->id,
                            'question_text' => substr($this->question->question_text, 0, 100) . (strlen($this->question->question_text) > 100 ? '...' : ''),
                            'type' => $this->question->question_type,
                            'difficulty' => $this->question->difficulty_level,
                            'approved' => $this->question->approved,
                            'has_options' => $this->question->questionOptions->isNotEmpty(),
                        ];
                    }),
                    'exam_info' => $this->whenLoaded('exam', function () {
                        return [
                            'id' => $this->exam->id,
                            'title' => $this->exam->exam_title,
                        ];
                    }),
                    'options_count' => $this->whenLoaded('question.questionOptions', function () {
                        return $this->question->questionOptions->count();
                    }),
                    'position' => $this->order_number,
                ];
            }),
            
            'analytics' => $this->when($request->routeIs('exam-questions.statistics'), function () {
                return [
                    'question_id' => $this->question_id,
                    'exam_id' => $this->exam_id,
                    'position' => $this->order_number,
                    'question_data' => $this->whenLoaded('question', function () {
                        return [
                            'type' => $this->question->question_type,
                            'difficulty' => $this->question->difficulty_level,
                            'has_options' => $this->question->questionOptions->isNotEmpty(),
                            'options_count' => $this->question->questionOptions->count(),
                            'approved' => $this->question->approved,
                        ];
                    }),
                    'performance_metrics' => [
                        'points_value' => $this->points ?? 1,
                        'difficulty_weight' => $this->getDifficultyWeight($this->question->difficulty_level),
                    ],
                ];
            }),
        ];
    }
    
    /**
     * Get human-readable question type label.
     *
     * @param  string  $type
     * @return string
     */
    private function getQuestionTypeLabel($type)
    {
        $labels = [
            'multiple_choice' => 'Multiple Choice',
            'true_false' => 'True/False',
            'essay' => 'Essay',
        ];
        
        return $labels[$type] ?? 'Unknown';
    }
    
    /**
     * Get human-readable difficulty label.
     *
     * @param  string  $difficulty
     * @return string
     */
    private function getDifficultyLabel($difficulty)
    {
        $labels = [
            'easy' => 'Easy',
            'medium' => 'Medium',
            'hard' => 'Hard',
        ];
        
        return $labels[$difficulty] ?? 'Not Set';
    }
    
    /**
     * Get difficulty weight for scoring calculations.
     *
     * @param  string  $difficulty
     * @return float
     */
    private function getDifficultyWeight($difficulty)
    {
        $weights = [
            'easy' => 1.0,
            'medium' => 1.5,
            'hard' => 2.0,
        ];
        
        return $weights[$difficulty] ?? 1.0;
    }
}
