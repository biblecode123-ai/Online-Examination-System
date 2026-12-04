<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStudyPlanTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_type' => ['sometimes', 'string', 'in:course,chapter,topic,sub_topic'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'chapter_id' => ['nullable', 'integer', 'exists:chapters,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'sub_topic_id' => ['nullable', 'integer', 'exists:sub_topics,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $targetType = $this->input('target_type');
            $courseId = $this->input('course_id');
            $chapterId = $this->input('chapter_id');
            $topicId = $this->input('topic_id');
            $subTopicId = $this->input('sub_topic_id');

            // Only validate if target_type is being updated
            if (!$targetType) {
                return;
            }

            // Count non-null target fields
            $nonNullCount = 0;
            if ($courseId) $nonNullCount++;
            if ($chapterId) $nonNullCount++;
            if ($topicId) $nonNullCount++;
            if ($subTopicId) $nonNullCount++;

            if ($nonNullCount !== 1) {
                $validator->errors()->add('target_type', 'Exactly one of course_id, chapter_id, topic_id, or sub_topic_id must be set based on target_type.');
            }

            // Validate that the correct field is set for the target_type
            switch ($targetType) {
                case 'course':
                    if (!$courseId || $chapterId || $topicId || $subTopicId) {
                        $validator->errors()->add('course_id', 'For target_type "course", only course_id should be set.');
                    }
                    break;
                case 'chapter':
                    if ($courseId || !$chapterId || $topicId || $subTopicId) {
                        $validator->errors()->add('chapter_id', 'For target_type "chapter", only chapter_id should be set.');
                    }
                    break;
                case 'topic':
                    if ($courseId || $chapterId || !$topicId || $subTopicId) {
                        $validator->errors()->add('topic_id', 'For target_type "topic", only topic_id should be set.');
                    }
                    break;
                case 'sub_topic':
                    if ($courseId || $chapterId || $topicId || !$subTopicId) {
                        $validator->errors()->add('sub_topic_id', 'For target_type "sub_topic", only sub_topic_id should be set.');
                    }
                    break;
            }
        });
    }
}
