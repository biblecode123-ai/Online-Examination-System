<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudySessionResource extends JsonResource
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
            'user_id' => $this->user_id,
            'study_plan_task_id' => $this->study_plan_task_id,
            'study_material_id' => $this->study_material_id,
            'session_type' => $this->session_type,
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'duration_seconds' => $this->duration_seconds,
            'duration_minutes' => $this->duration_seconds ? round($this->duration_seconds / 60, 2) : 0,
            'duration_hours' => $this->duration_seconds ? round($this->duration_seconds / 3600, 2) : 0,
            'completion_percentage' => $this->completion_percentage,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Relationships
            'user' => new UserResource($this->whenLoaded('user')),
            'task' => new StudyPlanTaskResource($this->whenLoaded('task')),
            'material' => new StudyMaterialResource($this->whenLoaded('material')),
        ];
    }
}
