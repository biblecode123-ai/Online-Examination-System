<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'curriculum_id' => $this->curriculum_id,
            'code' => $this->code,
            'name' => $this->name,
            'credit_hours' => $this->credit_hours,
            'year_level' => $this->year_level,
            'semester' => $this->semester,
            'description' => $this->description,
            'learning_objectives' => $this->learning_objectives,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relations
            'curriculum' => $this->whenLoaded('curriculum', function() {
                return [
                    'id' => $this->curriculum->id,
                    'name' => $this->curriculum->name,
                    'version' => $this->curriculum->version,
                    'academic_year' => $this->curriculum->academic_year,
                    'is_active' => $this->curriculum->is_active,
                ];
            }),
            'departments' => $this->whenLoaded('departments', function() {
                return $this->departments->map(fn($d) => [
                    'id' => $d->id,
                    'name' => $d->name,
                    'code' => $d->code,
                ]);
            }),
            'chapters' => ChapterResource::collection($this->whenLoaded('chapters')),

            // Counts
            'chapters_count' => $this->chapters_count ?? ($this->relationLoaded('chapters') ? $this->chapters->count() : 0),
            'topics_count' => $this->topics_count ?? ($this->relationLoaded('topics') ? $this->topics->count() : 0),
            'questions_count' => $this->questions_count ?? ($this->relationLoaded('questions') ? $this->questions->count() : 0),
        ];
    }
}
