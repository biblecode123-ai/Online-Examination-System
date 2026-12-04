<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentExamPreferenceResource extends JsonResource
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
            'student_id' => $this->student_id,
            'category_id' => $this->category_id,
            'department_id' => $this->department_id,
            'preferred_difficulty' => $this->preferred_difficulty,
            'preferred_topics' => $this->preferred_topics,
            'preferred_time_limit' => $this->preferred_time_limit,
            'notification_settings' => $this->notification_settings,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include student when loaded
            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'telegram_username' => $this->student->telegram_username,
                ];
            }),
            
            // Include category when loaded
            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                ];
            }),
            
            // Include department when loaded
            'department' => $this->whenLoaded('department', function () {
                return [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                ];
            }),
            
            'summary' => $this->when($request->routeIs('student-exam-preferences.index'), function () {
                return [
                    'id' => $this->id,
                    'student_name' => $this->whenLoaded('student', function () {
                        return $this->student->name;
                    }),
                    'category_name' => $this->whenLoaded('category', function () {
                        return $this->category->name;
                    }),
                    'department_name' => $this->whenLoaded('department', function () {
                        return $this->department->name;
                    }),
                    'preferred_difficulty' => $this->preferred_difficulty,
                    'created_at' => $this->created_at,
                ];
            }),
        ];
    }
}
