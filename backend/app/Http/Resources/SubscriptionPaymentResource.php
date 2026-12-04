<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPaymentResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan_name,
            'plan_price' => $this->plan_price ? (float) $this->plan_price : null,
            'payment_account_id' => $this->payment_account_id,
            'amount' => (float) $this->amount,
            'payment_method' => $this->payment_method,
            'transaction_id' => $this->transaction_id,
            'screenshot' => $this->screenshot,
            'screenshot_url' => $this->screenshot ? asset('storage/' . $this->screenshot) : null,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'notes' => $this->notes,
            'admin_note' => $this->admin_note,
            'admin_id' => $this->admin_id,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'receipt_uploaded_at' => $this->receipt_uploaded_at?->toIso8601String(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                ];
            }),
            'plan' => $this->whenLoaded('plan'),
            'admin' => $this->whenLoaded('admin', function () {
                return [
                    'id' => $this->admin->id,
                    'name' => $this->admin->name,
                ];
            }),
            'paymentAccount' => $this->whenLoaded('paymentAccount', function () {
                return [
                    'id' => $this->paymentAccount->id,
                    'name' => $this->paymentAccount->name,
                    'account_number' => $this->paymentAccount->account_number,
                    'account_type' => $this->paymentAccount->account_type,
                    'bank_name' => $this->paymentAccount->bank_name,
                ];
            }),
        ];
    }
}
