<?php

namespace App\Http\Resources\V1\Student;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentTestimonialResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'testimonial' => $this->testimonial,
            'rating' => $this->rating,
            'formatted_rating' => $this->formatted_rating,
            'is_approved' => $this->is_approved,
            'is_featured' => $this->is_featured,
            'student_name' => $this->display_name,
            'student_avatar' => $this->display_avatar,
            'course_or_exam' => $this->course_or_exam,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'student' => $this->when(
                $this->resource->relationLoaded('student'),
                function () {
                    return [
                        'id' => $this->student->id,
                        'name' => $this->student->name,
                        'avatar' => $this->student->avatar,
                    ];
                }
            ),
        ];
    }
}
