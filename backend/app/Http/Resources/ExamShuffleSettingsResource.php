<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ExamShuffleSettings
 */
class ExamShuffleSettingsResource extends JsonResource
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
            'shuffle_questions' => $this->shuffle_questions,
            'shuffle_options' => $this->shuffle_options,
            'shuffle_type' => $this->shuffle_type,
            'shuffle_specific_questions' => $this->shuffle_specific_questions,
            'enabled' => $this->enabled,
            'is_active' => $this->isActive(),
            'summary' => $this->summary,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'exam' => $this->when(
                $this->resource->relationLoaded('exam'),
                function () {
                    return [
                        'id' => $this->exam->id,
                        'exam_title' => $this->exam->exam_title,
                        'is_real_exam' => $this->exam->category->is_real_exam ?? false,
                    ];
                }
            ),
            'creator' => $this->when(
                $this->resource->relationLoaded('creator'),
                function () {
                    return [
                        'id' => $this->creator->id,
                        'name' => $this->creator->name,
                        'role' => $this->creator->role,
                    ];
                }
            ),
            'question_rules_count' => $this->when(
                $this->resource->relationLoaded('questionRules'),
                $this->questionRules->count()
            ),
        ];
    }
}
