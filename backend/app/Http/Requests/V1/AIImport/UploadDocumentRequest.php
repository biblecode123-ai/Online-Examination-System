<?php

namespace App\Http\Requests\V1\AIImport;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (!$this->user()) {
            return false;
        }
        $role = $this->user()->role;
        $roleSlug = $role?->slug ?? '';
        return in_array($roleSlug, ['admin', 'encoder']);
    }

    public function rules(): array
    {
        $maxSize = (int) config('services.ai_import.max_upload_size_mb', 50);
        return [
            'file' => 'required|file|max:' . ($maxSize * 1024) . '|mimes:pdf,doc,docx,txt',
            'import_mode' => 'nullable|in:extraction,generation',
            'language' => 'nullable|string|max:10',
            'exam_id' => 'nullable|integer|exists:exams,id',
            'department' => 'nullable|string|max:255',
            'course' => 'nullable|string|max:255',
            'chapter' => 'nullable|string|max:255',
            'topic' => 'nullable|string|max:255',
            'question_type' => 'nullable|in:multiple_choice,true_false,essay,blank,matching',
            'difficulty' => 'nullable|in:easy,medium,hard',
            'bloom_level' => 'nullable|in:remember,understand,apply,analyze,evaluate,create,auto',
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Please upload a document file.',
            'file.mimes' => 'Accepted formats: PDF, DOC, DOCX, TXT.',
            'file.max' => 'File size exceeds the maximum allowed limit.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => $validator->errors(),
        ], 422));
    }
}
