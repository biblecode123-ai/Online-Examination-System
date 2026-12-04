<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudyMaterialResource extends JsonResource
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
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'level' => $this->level,
            'status' => $this->status,
            'department_id' => $this->department_id,
            'material_type' => $this->material_type,
            'youtube_id' => $this->youtube_id,
            'file_path' => $this->file_path,
            'material_url' => $this->material_url,
            'original_filename' => $this->original_filename,
            'file_extension' => $this->file_extension,
            'file_size' => $this->file_size,
            'video_duration' => $this->video_duration,
            'course_id' => $this->course_id,
            'chapter_id' => $this->chapter_id,
            'topic_id' => $this->topic_id,
            'sub_topic_id' => $this->sub_topic_id,
            // Full note content is staff-only: students must read short notes
            // through the protected viewer endpoint (auth + entitlement + rate
            // limit + sanitize + access logging). Generic material detail is for
            // CMS editing, so raw content never reaches student payloads.
            // Full note content is staff-only: students must read short notes
            // through the protected viewer endpoint (auth + entitlement + rate
            // limit + sanitize + access logging). Generic material detail is
            // for CMS editing, so raw content never reaches student payloads.
            'content' => $this->when(self::staffContentAllowed(), $this->content),
            'extracted_content' => $this->when(self::staffContentAllowed() && $this->extracted_content, $this->extracted_content),
            'cleaned_content' => $this->when(self::staffContentAllowed() && $this->cleaned_content, $this->cleaned_content),
            'content_indexed' => $this->content_indexed,
            'indexed_at' => $this->indexed_at,
            'created_by' => $this->created_by,
            'is_active' => $this->is_active,
            'audience' => $this->audience ?? 'public',
            'audience_user_ids' => $this->when($this->relationLoaded('audienceAssignments'), function () {
                return $this->audienceAssignments->pluck('user_id');
            }),
            'download_count' => $this->download_count,
            'view_count' => $this->view_count,
            'total_study_time' => $this->total_study_time,
            'rating' => $this->rating,
            'is_recommended' => $this->is_recommended,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Relationships
            'course' => new CourseResource($this->whenLoaded('course')),
            'chapter' => new ChapterResource($this->whenLoaded('chapter')),
            'topic' => new TopicResource($this->whenLoaded('topic')),
            'sub_topic' => new SubTopicResource($this->whenLoaded('subTopic')),
            'creator' => new UserResource($this->whenLoaded('creator')),
        ];
    }

    /**
     * Whether the current request comes from CMS staff (admin/encoder/teacher).
     * Evaluated once per serialization; guests/students always get false.
     */
    private static function staffContentAllowed(): bool
    {
        $user = function_exists('request') ? request()->user('sanctum') : null;

        return \App\Services\EntitlementService::isStaff($user);
    }
}
