<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudyTaskCompletionRequirementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'study_plan_task_id' => $this->study_plan_task_id,
            'requirement_type' => $this->requirement_type,
            'requirement_value' => $this->requirement_value,
            'is_completed' => $this->is_completed,
            'completed_at' => $this->completed_at,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Relationships
            'task' => new StudyPlanTaskResource($this->whenLoaded('task')),
        ];
    }
}
