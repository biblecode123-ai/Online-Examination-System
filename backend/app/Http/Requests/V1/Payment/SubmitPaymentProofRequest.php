<?php

namespace App\Http\Requests\V1\Payment;

use App\Models\SubscriptionPayment;
use Illuminate\Foundation\Http\FormRequest;

class SubmitPaymentProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => 'required|exists:plans,id',
            'amount' => 'required|numeric|min:0',
            'transaction_id' => ['nullable', 'string', SubscriptionPayment::transactionIdUniqueRule($this->user()?->id ?? 0)],
            'payment_method' => 'nullable|string',
            'screenshot' => 'required|image|mimes:jpg,jpeg,png|max:4096',
            'notes' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'transaction_id.unique' => SubscriptionPayment::TX_ID_UNIQUE_MESSAGE,
        ];
    }
}
