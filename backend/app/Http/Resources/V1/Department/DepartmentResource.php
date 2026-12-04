<?php

namespace App\Http\Resources\V1\Department;

use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'college_id' => $this->college_id,
            'exam_category_id' => $this->exam_category_id,
            'category_label' => $this->examCategory?->slug === 'coc' ? 'COC' : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'college' => $this->whenLoaded('college', function () {
                return [
                    'id' => $this->college->id,
                    'name' => $this->college->name,
                    'abbreviation' => $this->college->abbreviation,
                ];
            }),

            'exam_category' => $this->whenLoaded('examCategory', function () {
                return [
                    'id' => $this->examCategory->id,
                    'name' => $this->examCategory->name,
                    'slug' => $this->examCategory->slug,
                ];
            }),

            'exams' => $this->whenLoaded('exams', function () {
                return $this->exams->map(function ($exam) {
                    return [
                        'id' => $exam->id,
                        'exam_title' => $exam->exam_title,
                        'total_time' => $exam->total_time,
                        'is_active' => $exam->is_active ?? true,
                    ];
                });
            }),

            'exams_count' => $this->when(isset($this->exams_count), $this->exams_count),
        ];
    }
}
