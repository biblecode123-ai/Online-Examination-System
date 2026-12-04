<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\QuestionResource;
use App\Http\Resources\ExamSectionResource;

class ExamResource extends JsonResource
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
            'exam_title' => $this->exam_title,
            'has_password' => ($this->password !== null && $this->password !== '')
                || ($this->exam_password_hash !== null && $this->exam_password_hash !== ''),
            'is_active' => $this->is_active ?? true,
            // Teacher-governed real exam lifecycle (null = not governed).
            // Ready = visible but not startable; Started = open for entry.
            'lifecycle_status' => $this->lifecycle_status ?? null,
            'is_premium' => $this->is_premium ?? false,
            'audience' => $this->audience ?? 'public',
            'audience_user_ids' => $this->when($this->relationLoaded('audienceAssignments'), function () {
                return $this->audienceAssignments->pluck('user_id');
            }),
            'total_time' => $this->total_time,
            // Academic year label (e.g. "2017 E.C."); null when unclassified.
            'academic_year' => $this->academic_year,
            'passing_percentage' => $this->passing_percentage ?? 50,
            // Quiz-specific availability window + optional League (null for non-quiz)
            'active_from' => $this->active_from,
            'active_until' => $this->active_until,
            'league_id' => $this->league_id,
            'category_id' => $this->category_id,
            'department_id' => $this->department_id,
            'course_id' => $this->course_id,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'questions_count' => $this->whenCounted('questions') ?? ($this->questions_count ?? 0),

            // Effective allowed attempt modes. Explicit per-exam configuration
            // wins; otherwise the category-derived defaults are returned so the
            // student UI shows exactly what the backend will accept.
            'allowed_modes' => $this->when(
                $this->relationLoaded('allowedModes') || $this->relationLoaded('category'),
                function () {
                    try {
                        return $this->getAllowedModeNames();
                    } catch (\Throwable $e) {
                        return ['test', 'study'];
                    }
                }
            ),

            'is_time_limited_quiz' => $this->when($this->category, function () {
                try {
                    return $this->isTimeLimitedQuiz();
                } catch (\Exception $e) {
                    return false;
                }
            }, false),
            'effective_time_limit' => $this->when($this->category, function () {
                try {
                    return $this->getEffectiveTimeLimit();
                } catch (\Exception $e) {
                    return null;
                }
            }, null),
            'has_countdown' => $this->when($this->category, function () {
                try {
                    return $this->hasCountdownEnabled();
                } catch (\Exception $e) {
                    return false;
                }
            }, false),
            'remaining_time_seconds' => $this->when($this->category, function () {
                try {
                    return $this->getRemainingTimeSeconds();
                } catch (\Exception $e) {
                    return null;
                }
            }, null),
            'is_time_expired' => $this->when($this->category, function () {
                try {
                    return $this->isTimeExpired();
                } catch (\Exception $e) {
                    return false;
                }
            }, false),

            'category' => $this->whenLoaded('category', function () {
                if (!$this->category) return null;
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'category_name' => $this->category->category_name ?? $this->category->name,
                    'slug' => $this->category->slug,
                    'description' => $this->category->description,
                ];
            }),

            'league' => $this->whenLoaded('league', function () {
                if (!$this->league) return null;
                return [
                    'id' => $this->league->id,
                    'name' => $this->league->name,
                    'slug' => $this->league->slug,
                ];
            }),

            'department' => $this->whenLoaded('department', function () {
                if (!$this->department) return null;
                return [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                    'college_id' => $this->department->college_id,
                    'college' => $this->department->college ? [
                        'id' => $this->department->college->id,
                        'name' => $this->department->college->name,
                        'abbreviation' => $this->department->college->abbreviation,
                    ] : null,
                ];
            }),

            'course' => $this->whenLoaded('course', function () {
                if (!$this->course) return null;
                return [
                    'id' => $this->course->id,
                    'name' => $this->course->name,
                    'code' => $this->course->code,
                ];
            }),

            'creator' => $this->whenLoaded('creator', function () {
                if (!$this->creator) return null;
                return [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                    'email' => $this->creator->email,
                ];
            }),

            'questions' => $this->when(
                $this->relationLoaded('questions'),
                fn() => QuestionResource::collection($this->questions),
            ),

            'exam_questions' => $this->when(
                $this->relationLoaded('questions'),
                function () {
                    return $this->questions->map(function ($question) {
                        return [
                            'id' => $question->pivot->id ?? $question->id,
                            'question_id' => $question->id,
                            'order_number' => $question->pivot->order_number ?? 0,
                            'points' => $question->pivot->points ?? 1,
                            'question' => new QuestionResource($question),
                        ];
                    });
                }
            ),

            'instructions' => $this->when(
                $this->relationLoaded('instructions'),
                function () {
                    return $this->instructions->sortBy('order_index')->values()->map(function ($instruction) {
                        return [
                            'id' => $instruction->id,
                            'content' => $instruction->content,
                            'order_index' => $instruction->order_index,
                            'is_active' => $instruction->is_active,
                        ];
                    });
                }
            ),

            'sections' => $this->when(
                $this->relationLoaded('sections'),
                fn() => ExamSectionResource::collection($this->sections),
            ),
        ];
    }
}
