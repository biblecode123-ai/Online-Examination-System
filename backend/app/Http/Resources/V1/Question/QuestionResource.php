<?php

namespace App\Http\Resources\V1\Question;

use Illuminate\Http\Resources\Json\JsonResource;

class QuestionResource extends JsonResource
{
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

            'merged_instructions' => $this->getInstructions(),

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

            'options' => $this->whenLoaded('options', function () use ($request) {
                return $this->options->map(function ($option) use ($request) {
                    $data = [
                        'id' => $option->id,
                        'option_text' => $option->option_text,
                    ];
                    // Answer-key protection: correct-answer metadata is only
                    // exposed to admin/encoder (same gate as the answer field).
                    if ($this->shouldIncludeAnswer($request)) {
                        $data['is_correct'] = (bool) $option->is_correct;
                    }
                    return $data;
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

            'is_approved' => $this->approved,
            'has_image' => ! empty($this->question_image),
            'has_options' => $this->whenLoaded('options', function () {
                return $this->options->isNotEmpty();
            }),
            'option_count' => $this->whenLoaded('options', function () {
                return $this->options->count();
            }),
            'correct_option_count' => $this->whenLoaded('options', function () use ($request) {
                return $this->shouldIncludeAnswer($request)
                    ? $this->options->where('is_correct', true)->count()
                    : null;
            }),
            'question_type_label' => $this->getQuestionTypeLabel(),
            'approval_status' => $this->getApprovalStatus(),
            'is_multiple_choice' => $this->question_type === 'multiple_choice',
            'is_true_false' => $this->question_type === 'true_false',
            'is_essay' => $this->question_type === 'essay',
        ];
    }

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

    private function shouldIncludeAnswer($request)
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        // Check BOTH representations of role: the legacy `role` string column
        // (admin/encoder) and the newer role_id → Role relation. hasAnyRole()
        // alone only reads the relation, which is null for legacy users.
        $legacyRole = $user->getAttribute('role');
        if (is_string($legacyRole) && in_array($legacyRole, ['admin', 'encoder'], true)) {
            return true;
        }

        return $user->hasAnyRole(['admin', 'encoder']);
    }

    private function getApprovalStatus()
    {
        return [
            'approved' => $this->approved,
            'status' => $this->approved ? 'Approved' : 'Pending',
            'badge_color' => $this->approved ? 'green' : 'yellow',
            'can_be_used_in_exams' => $this->approved,
        ];
    }

    private function getInstructions()
    {
        try {
            $service = app(\App\Services\InstructionService::class);
            if (!$service) return [];

            $exam = null;
            if ($this->exam_id) {
                $exam = \App\Models\Exam::find($this->exam_id);
            } elseif ($this->relationLoaded('exam')) {
                $exam = $this->exam;
            }

            return $service->getMergedInstructions($this->resource, $exam);
        } catch (\Throwable $e) {
            \Log::warning('QuestionResource instructions error: ' . $e->getMessage());
            return [];
        }
    }
}
