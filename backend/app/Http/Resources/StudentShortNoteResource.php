<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Controlled student-facing payload for a protected Short Note.
 *
 * The student API must never expose administrative metadata (created_by,
 * file_path, indexed_at, audience assignments, extraction artifacts).
 * The note content is delivered ONLY through the single-authorized-detail
 * endpoint; list responses use the ListItem form below.
 */
class StudentShortNoteResource extends JsonResource
{
    /**
     * The one resource the student receives for reading a note. Content is
     * sanitized upstream by ShortNoteProtectionService (script/style/iframes
     * and event-handler attributes stripped, safe subset of markup kept).
     */
    /**
     * Signature matches the parent JsonResource::toArray($request) verbatim —
     * adding parameter/return types here is a fatal incompatibility on
     * PHP < 8.1 covariance rules for this Laravel version.
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'content' => $this->when(isset($this->resource->protected_content), $this->resource->protected_content),
            'material_type' => $this->material_type,
            'youtube_id' => $this->youtube_id,
            // Guard on the loaded relation being non-null as well: materials
            // without a course/chapter/topic load the relation as null.
            'course' => $this->when($this->relationLoaded('course') && $this->course, fn () => [
                'id' => $this->course->id,
                'name' => $this->course->name,
                'code' => $this->course->code,
            ]),
            'chapter' => $this->when($this->relationLoaded('chapter') && $this->chapter, fn () => [
                'id' => $this->chapter->id,
                'name' => $this->chapter->name,
            ]),
            'topic' => $this->when($this->relationLoaded('topic') && $this->topic, fn () => [
                'id' => $this->topic->id,
                'name' => $this->topic->name ?? $this->topic->topic_name ?? null,
            ]),
            'protection' => $this->resource->protection_flags ?? null,
            'reading' => [
                'view_count' => $this->view_count,
                'rating' => $this->rating,
            ],
        ];
    }

    /**
     * Reduced shape for list endpoints: identification and navigation only —
     * never the content itself, so the full document cannot be harvested
     * by walking pages of the list API.
     */
    public static function listShape($resource): array
    {
        return [
            'id' => $resource->id,
            'title' => $resource->title,
            'description' => $resource->description,
            // Hard-capped teaser lines for card UIs (max 5 × 140 chars) —
            // never the full note body.
            'content_bullets' => $resource->content_bullets,
            'material_type' => $resource->material_type,
            'audience' => $resource->audience ?? 'public',
            'course' => $resource->relationLoaded('course') && $resource->course ? [
                'id' => $resource->course->id,
                'name' => $resource->course->name,
            ] : null,
            'chapter' => $resource->relationLoaded('chapter') && $resource->chapter ? [
                'id' => $resource->chapter->id,
                'name' => $resource->chapter->name,
            ] : null,
            'topic' => $resource->relationLoaded('topic') && $resource->topic ? [
                'id' => $resource->topic->id,
                'name' => $resource->topic->name ?? $resource->topic->topic_name ?? null,
            ] : null,
            'rating' => $resource->rating,
            'is_recommended' => $resource->is_recommended,
            'view_count' => $resource->view_count,
        ];
    }
}
