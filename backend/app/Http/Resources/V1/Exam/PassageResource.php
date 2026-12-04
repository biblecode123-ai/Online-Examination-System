<?php

namespace App\Http\Resources\V1\Exam;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\V1\Question\QuestionResource;

class PassageResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'questions' => QuestionResource::collection($this->whenLoaded('questions')),
            'questions_count' => $this->questions_count ?? $this->whenLoaded('questions', function() {
                return $this->questions->count();
            }),
        ];
    }
}
