<?php

namespace App\Http\Resources\V1\Student;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentExamPreferenceResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'category_id' => $this->category_id,
            'department_id' => $this->department_id,
            'preferred_difficulty' => $this->preferred_difficulty,
            'preferred_topics' => $this->preferred_topics,
            'preferred_time_limit' => $this->preferred_time_limit,
            'notification_settings' => $this->notification_settings,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'telegram_username' => $this->student->telegram_username,
                ];
            }),

            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                ];
            }),

            'department' => $this->whenLoaded('department', function () {
                return [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                ];
            }),
        ];
    }
}
