<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class QuestionResource extends JsonResource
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
            'question_text' => $this->question_text,
            'question_image' => $this->question_image,
            'question_type' => $this->question_type,
            'topic_id' => $this->topic_id,
            'sub_topic_id' => $this->sub_topic_id,
            'course_id' => $this->course_id,
            'chapter_id' => $this->chapter_id,
            'difficulty' => $this->difficulty,
            'domain' => $this->domain,
            'bloom_level' => $this->bloom_level,
            'created_by' => $this->created_by,
            'approved' => $this->approved,
            'answer' => $this->when($this->shouldIncludeAnswer($request), $this->answer),
            'points' => $this->points ?? 1,
            'order_number' => $this->order_number,
            'exam_id' => $this->exam_id,
            'explanation' => $this->explanation,
            'passage_id' => $this->passage_id,
            'group_id' => $this->group_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Hierarchical Instructions (Unified System)
            'merged_instructions' => $this->getInstructions(),

            // Include relationships when loaded
            'topic' => $this->whenLoaded('topic', function () {
                return [
                    'id' => $this->topic->id,
                    'topic_name' => $this->topic->topic_name,
                ];
            }),
            
            'passage' => $this->whenLoaded('passage', function () {
                return [
                    'id' => $this->passage->id,
                    'title' => $this->passage->title,
                    // content is included only when loaded
                    'content' => $this->passage->content,
                ];
            }),

            'group' => $this->whenLoaded('group', function () {
                return [
                    'id' => $this->group->id,
                    'title' => $this->group->title,
                    'description' => $this->group->description,
                ];
            }),

            'difficulty_index' => $this->difficulty_index,
            'difficulty_level' => $this->difficulty_level,

            'options' => $this->whenLoaded('options', function () {
                return $this->options->map(function ($option) {
                    return [
                        'id' => $option->id,
                        'option_text' => $option->option_text,
                        'is_correct' => $option->is_correct,
                    ];
                });
            }),

            'matching_pairs' => $this->whenLoaded('matchingPairs', function () {
                return $this->matchingPairs->map(function ($pair) {
                    return [
                        'id' => $pair->id,
                        'left_item' => $pair->left_item,
                        'right_item' => $pair->right_item,
                    ];
                });
            }),

            'creator' => $this->whenLoaded('createdBy', function () {
                return [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'email' => $this->createdBy->email,
                    'role' => $this->createdBy->role,
                ];
            }),

            // Multiple images support
            'images' => $this->whenLoaded('images', function () {
                return $this->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'url' => asset('storage/'.$image->image_url),
                        'image_url' => $image->image_url,
                        'sort_order' => $image->sort_order,
                    ];
                });
            }),

            'has_multiple_images' => $this->whenLoaded('images', function () {
                return $this->images->isNotEmpty();
            }),

            'image_count' => $this->whenLoaded('images', function () {
                return $this->images->count();
            }),

            // Computed properties
            'is_approved' => $this->approved,
            'has_image' => ! empty($this->question_image),
            'has_options' => $this->whenLoaded('options', function () {
                return $this->options->isNotEmpty();
            }),
            'option_count' => $this->whenLoaded('options', function () {
                return $this->options->count();
            }),
            'correct_option_count' => $this->whenLoaded('options', function () {
                return $this->options->where('is_correct', true)->count();
            }),
            'question_type_label' => $this->getQuestionTypeLabel(),
            'approval_status' => $this->getApprovalStatus(),
            'is_multiple_choice' => $this->question_type === 'multiple_choice',
            'is_true_false' => $this->question_type === 'true_false',
            'is_essay' => $this->question_type === 'essay',

            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('questions.index'), function () {
                return [
                    'id' => $this->id,
                    'question_text' => $this->question_text,
                    'type' => $this->question_type,
                    'approved' => $this->approved,
                    'topic' => $this->whenLoaded('topic', function () {
                        return $this->topic->topic_name;
                    }),
                    'created_at' => $this->created_at,
                ];
            }),

            'detailed' => $this->when($request->routeIs('questions.show'), function () {
                return [
                    'full_question' => $this->question_text,
                    'question_image' => $this->question_image,
                    'type_details' => [
                        'type' => $this->question_type,
                        'label' => $this->getQuestionTypeLabel(),
                        'requires_options' => in_array($this->question_type, ['multiple_choice', 'true_false']),
                    ],
                    'topic_info' => $this->whenLoaded('topic'),
                    'options_info' => $this->whenLoaded('questionOptions', function () {
                        return [
                            'has_options' => $this->questionOptions->isNotEmpty(),
                            'total_options' => $this->questionOptions->count(),
                            'correct_options' => $this->questionOptions->where('is_correct', true)->count(),
                        ];
                    }),
                    'creator_info' => $this->whenLoaded('creator'),
                    'approval_info' => [
                        'approved' => $this->approved,
                        'status' => $this->getApprovalStatus(),
                    ],
                ];
            }),

            'exam_ready' => $this->when($request->routeIs('questions.exam-prep') || $request->routeIs('questions.random'), function () use ($request) {
                return [
                    'id' => $this->id,
                    'question_text' => $this->question_text,
                    'question_image' => $this->question_image,
                    'type' => $this->question_type,
                    'options' => $this->whenLoaded('options', function () use ($request) {
                        return $this->options->map(function ($option) use ($request) {
                            $data = [
                                'id' => $option->id,
                                'option_text' => $option->option_text,
                            ];
                            // Include is_correct in study mode
                            if ($request->get('mode') === 'study') {
                                $data['is_correct'] = $option->is_correct;
                            }
                            return $data;
                        });
                    }),
                ];
            }),

            'management' => $this->when($request->routeIs('content.questions') || $request->routeIs('questions.approved') || $request->routeIs('questions.pending'), function () {
                return [
                    'id' => $this->id,
                    'question_text' => substr($this->question_text, 0, 100).(strlen($this->question_text) > 100 ? '...' : ''),
                    'type' => $this->question_type,
                    'approved' => $this->approved,
                    'has_options' => $this->whenLoaded('questionOptions', function () {
                        return $this->questionOptions->isNotEmpty();
                    }),
                    'topic' => $this->whenLoaded('topic', function () {
                        return $this->topic->topic_name;
                    }),
                    'creator' => $this->whenLoaded('creator', function () {
                        return $this->creator->name;
                    }),
                    'created_at' => $this->created_at,
                    'approval_status' => $this->getApprovalStatus(),
                ];
            }),
        ];
    }

    /**
     * Get human-readable question type label.
     *
     * @return string
     */
    private function getQuestionTypeLabel()
    {
        $labels = [
            'multiple_choice' => 'Multiple Choice',
            'mcq' => 'Multiple Choice',
            'true_false' => 'True/False',
            'matching' => 'Matching',
            'blank' => 'Fill-in-the-Blank',
            'essay' => 'Essay',
        ];

        return $labels[$this->question_type] ?? 'Unknown';
    }

    /**
     * Determine if the answer should be included in the response.
     * Answer is ONLY shown for admin and encoder users - never exposed to students.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool
     */
    private function shouldIncludeAnswer($request)
    {
        // CRITICAL: Answer is only shown for admin and encoder roles
        // Never expose answers to students, even via query parameters
        $user = $request->user();
        if (!$user) return false;
        $role = $user->role;
        $roleSlug = is_object($role) ? ($role->slug ?? $role->name ?? '') : (string) $role;
        return in_array(strtolower($roleSlug), ['admin', 'encoder']);

        // Never include answer for any other case
        return false;
    }

    /**
     * Get approval status with human-readable text.
     *
     * @return array
     */
    private function getApprovalStatus()
    {
        return [
            'approved' => $this->approved,
            'status' => $this->approved ? 'Approved' : 'Pending',
            'badge_color' => $this->approved ? 'green' : 'yellow',
            'can_be_used_in_exams' => $this->approved,
        ];
    }
    /**
     * Get merged instructions safely.
     * Optimized to avoid N+1 queries.
     */
    private function getInstructions()
    {
        $instructions = collect();

        // 1. Question-level instructions
        if ($this->instructions) {
            $instructions = $instructions->concat($this->instructions);
        }

        // 2. Passage-level instructions
        if ($this->whenLoaded('passage') && $this->passage && $this->passage->instructions) {
            $instructions = $instructions->concat($this->passage->instructions);
        }

        // 3. Group-level instructions
        if ($this->whenLoaded('group') && $this->group && $this->group->instructions) {
            $instructions = $instructions->concat($this->group->instructions);
        }

        return $instructions->map(function ($instruction) {
            return [
                'id' => $instruction->id,
                'content' => $instruction->content,
                'type' => $instruction->type,
                'order_index' => $instruction->order_index,
                // Adding context info helps the frontend render it correctly
                'context_type' => $instruction->context_type, 
            ];
        })->values();
    }
}
