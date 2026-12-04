<?php

namespace App\Http\Requests\V1\Topic;

use Illuminate\Foundation\Http\FormRequest;

class StoreTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'topic_name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ];
    }
}
