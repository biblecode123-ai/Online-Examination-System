<?php

namespace App\Http\Resources\V1\Exam;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\V1\Question\QuestionResource;

class ExamResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'exam_title' => $this->exam_title,
            'has_password' => $this->password ? true : false,
            'is_active' => $this->is_active ?? true,
            'is_premium' => $this->is_premium ?? false,
            'audience' => $this->audience ?? 'public',
            'audience_user_ids' => $this->when($this->relationLoaded('audienceAssignments'), function () {
                return $this->audienceAssignments->pluck('user_id');
            }),
            'total_time' => $this->total_time,
            'category_id' => $this->category_id,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'questions_count' => $this->questions_count,

            'is_time_limited_quiz' => $this->isTimeLimitedQuiz(),
            'effective_time_limit' => $this->getEffectiveTimeLimit(),
            'has_countdown' => $this->hasCountdownEnabled(),
            'remaining_time_seconds' => $this->getRemainingTimeSeconds(),
            'is_time_expired' => $this->isTimeExpired(),

            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'category_name' => $this->category->category_name ?? $this->category->name,
                    'slug' => $this->category->slug,
                    'description' => $this->category->description,
                ];
            }),

            'department' => $this->whenLoaded('department', function () {
                return [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                    'college_id' => $this->department->college_id,
                    'college' => $this->department->college ? [
                        'id' => $this->department->college->id,
                        'name' => $this->department->college->name,
                        'abbreviation' => $this->department->college->abbreviation,
                    ] : null,
                ];
            }),

            'creator' => $this->whenLoaded('creator', function () {
                return [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                    'email' => $this->creator->email,
                ];
            }),

            'questions' => $this->whenLoaded('questions', function () {
                return QuestionResource::collection($this->questions);
            }),

            'exam_questions' => $this->whenLoaded('questions', function () {
                return $this->questions->map(function ($question) {
                    return [
                        'id' => $question->id,
                        'question_id' => $question->id,
                        'order_number' => $question->order_number,
                        'points' => $question->points ?? 1,
                        'question' => new QuestionResource($question),
                    ];
                });
            }),

            'instructions' => $this->whenLoaded('instructions', function () {
                return $this->instructions->sortBy('order_index')->values()->map(function ($instruction) {
                    return [
                        'id' => $instruction->id,
                        'content' => $instruction->content,
                        'order_index' => $instruction->order_index,
                        'is_active' => $instruction->is_active,
                    ];
                });
            }),
        ];
    }
}
