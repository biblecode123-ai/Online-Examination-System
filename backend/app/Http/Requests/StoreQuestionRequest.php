<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreQuestionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'topic_id' => 'nullable|integer|exists:topics,id',
            'question_text' => 'required|string',
            'question_type' => 'required|string|in:mcq,multiple_choice,essay,blank,matching,true_false',
            'explanation' => 'nullable|string',
            'images' => 'nullable|array',
            'images.*' => 'string',
            'options' => 'nullable|array',
            'options.*.label' => 'required_with:options|string|size:1',
            'options.*.text' => 'required_with:options|string',
            'options.*.is_correct' => 'required_with:options|boolean',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'topic_id.required' => 'Topic ID is required',
            'topic_id.exists' => 'Selected topic does not exist',
            'question_text.required' => 'Question text is required',
            'question_type.required' => 'Question type is required',
            'question_type.in' => 'Question type must be one of: mcq, multiple_choice, essay, blank, matching, true_false',
        ];
    }
}
