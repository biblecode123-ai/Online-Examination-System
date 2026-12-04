<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UploadStudyMaterialRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:blueprint,short_note,book,other',
            'material_type' => 'required|in:pdf,doc,docx,txt,image,video,youtube_link,other',
            'file' => 'required_if:material_type,pdf,doc,docx,txt,image,video|file|max:102400',
            'material_url' => 'required_if:material_type,youtube_link|url',
            'youtube_id' => 'nullable|string|max:50',
            'video_duration' => 'nullable|integer|min:0',
            'course_id' => 'required|exists:courses,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'boolean',
            'is_recommended' => 'boolean',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $data = $this->validated();
            if (!empty($data['chapter_id']) && empty($data['course_id'])) {
                $validator->errors()->add('chapter_id', 'course_id is required when chapter_id is provided');
            }
            if (!empty($data['topic_id']) && empty($data['chapter_id'])) {
                $validator->errors()->add('topic_id', 'chapter_id is required when topic_id is provided');
            }
            if (!empty($data['sub_topic_id']) && empty($data['topic_id'])) {
                $validator->errors()->add('sub_topic_id', 'topic_id is required when sub_topic_id is provided');
            }
        });
    }

    public function messages(): array
    {
        return [
            'course_id.required' => 'Course is required for all study materials',
            'file.required_if' => 'File is required when material type is pdf, doc, docx, txt, image, or video',
            'file.max' => 'File size must not exceed 100MB',
            'material_url.required_if' => 'Material URL is required when material type is youtube_link',
            'material_url.url' => 'Material URL must be a valid URL',
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422)
        );
    }
}
