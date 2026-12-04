<?php

namespace App\Http\Resources\V1\College;

use Illuminate\Http\Resources\Json\JsonResource;

class CollegeResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'abbreviation' => $this->abbreviation,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'departments' => $this->whenLoaded('departments', function () {
                return $this->departments->map(function ($department) {
                    return [
                        'id' => $department->id,
                        'name' => $department->name,
                        'college_id' => $department->college_id,
                    ];
                });
            }),

            'departments_count' => $this->when(isset($this->departments_count), $this->departments_count),
        ];
    }
}
