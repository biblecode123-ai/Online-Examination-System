<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamSectionResource extends JsonResource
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
            'heading_style' => $this->heading_style,
            'numbering_style' => $this->numbering_style,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'shared_material_type' => $this->shared_material_type,
            'shared_material_content' => $this->shared_material_content,
            'media_references' => $this->media_references,
            'order' => $this->order,
            'formatted_heading' => $this->formatted_heading,
            // Only the ids travel here: the question bodies (and their answer
            // keys) are served by the student-safe exam endpoints, never by a
            // resource that may reach a student context.
            'question_ids' => $this->when($this->relationLoaded('questions'), function () {
                return $this->questions->pluck('id')->values();
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
