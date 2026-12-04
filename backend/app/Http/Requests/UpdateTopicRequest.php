<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id') ?? $this->route('topic') ?? $this->id;

        return [
            'topic_name' => 'sometimes|required|string|max:255|unique:topics,topic_name,' . $id,
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'course_id' => 'nullable|integer|exists:courses,id',
            'description' => 'nullable|string|max:1000',
            'difficulty_level' => 'nullable|in:beginner,intermediate,advanced',
            'estimated_hours' => 'nullable|integer|min:1|max:1000',
            'prerequisites' => 'nullable|array',
            'learning_objectives' => 'nullable|array',
            'tags' => 'nullable|array',
            'is_active' => 'boolean',
            'metadata' => 'nullable|array',
        ];
    }
}
