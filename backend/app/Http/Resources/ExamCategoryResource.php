<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $data = [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            'created_at'  => $this->created_at,
            'updated_at'  => $this->updated_at,
            
            // Include optional stats if available
            'question_count' => $this->question_count ?? 0,
            'exam_count' => $this->exam_count ?? $this->exams_count ?? 0,
            'active_exams' => $this->active_exams ?? $this->active_exams_count ?? 0,
            
            // Include relationships when loaded
            'topics' => $this->whenLoaded('topics', function () {
                return $this->topics->map(function ($topic) {
                    return [
                        'id' => $topic->id,
                        'subject' => $topic->subject,
                        'topic_name' => $topic->topic_name,
                    ];
                });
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

            'departments' => $this->whenLoaded('departments', function () {
                return $this->departments->map(function ($dept) {
                    return [
                        'id' => $dept->id,
                        'name' => $dept->name,
                        'abbreviation' => $dept->abbreviation,
                        'college_id' => $dept->college_id,
                    ];
                });
            }),
        ];

        return $data;
    }
}
