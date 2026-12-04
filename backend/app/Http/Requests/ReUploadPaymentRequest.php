<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReUploadPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'screenshot' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
