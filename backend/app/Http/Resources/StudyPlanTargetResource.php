<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudyPlanTargetResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'study_plan_id' => $this->study_plan_id,
            'target_type' => $this->target_type,
            'course_id' => $this->course_id,
            'chapter_id' => $this->chapter_id,
            'topic_id' => $this->topic_id,
            'sub_topic_id' => $this->sub_topic_id,
            'created_at' => $this->created_at ? $this->created_at->toIso8601String() : null,
            'updated_at' => $this->updated_at ? $this->updated_at->toIso8601String() : null,
            // Include related models if loaded
            'course' => $this->whenLoaded('course'),
            'chapter' => $this->whenLoaded('chapter'),
            'topic' => $this->whenLoaded('topic'),
            'subTopic' => $this->whenLoaded('subTopic'),
        ];
    }
}
