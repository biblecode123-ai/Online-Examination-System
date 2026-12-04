<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\QuestionShuffleRule
 */
class QuestionShuffleRuleResource extends JsonResource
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
            'shuffle_options' => $this->shuffle_options,
            'option_groups' => $this->option_groups,
            'keep_correct_position' => $this->keep_correct_position,
            'shuffle_notes' => $this->shuffle_notes,
            'is_override' => $this->isOverride(),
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
                    ];
                }
            ),
            'question' => $this->when(
                $this->resource->relationLoaded('question'),
                function () {
                    return [
                        'id' => $this->question->id,
                        'question_text' => $this->question->question_text,
                        'question_type' => $this->question->question_type,
                        'options_count' => $this->question->options->count(),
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
            'effective_settings' => $this->getEffectiveSettings(),
        ];
    }
}
