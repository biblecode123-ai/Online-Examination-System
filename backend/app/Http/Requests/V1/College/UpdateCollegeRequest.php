<?php

namespace App\Http\Requests\V1\College;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCollegeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            'abbreviation' => 'nullable|string|max:10',
        ];
    }
}
