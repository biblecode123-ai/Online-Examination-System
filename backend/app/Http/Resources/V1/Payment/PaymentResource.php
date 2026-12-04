<?php

namespace App\Http\Resources\V1\Payment;

use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan_name,
            'plan_price' => $this->plan_price,
            'payment_account_id' => $this->payment_account_id,
            'amount' => $this->amount,
            'transaction_id' => $this->transaction_id,
            'payment_method' => $this->payment_method,
            'screenshot' => $this->screenshot,
            'notes' => $this->notes,
            'admin_note' => $this->admin_note,
            'status' => $this->status,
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

            'plan' => $this->whenLoaded('plan', function () {
                return [
                    'id' => $this->plan->id,
                    'name' => $this->plan->name,
                    'price' => $this->plan->price,
                    'duration_days' => $this->plan->duration_days,
                ];
            }),

            'admin' => $this->whenLoaded('admin', function () {
                return [
                    'id' => $this->admin->id,
                    'name' => $this->admin->name,
                    'email' => $this->admin->email,
                ];
            }),

            'paymentAccount' => $this->whenLoaded('paymentAccount', function () {
                return [
                    'id' => $this->paymentAccount->id,
                    'name' => $this->paymentAccount->name,
                    'account_number' => $this->paymentAccount->account_number,
                    'account_type' => $this->paymentAccount->account_type,
                    'bank_name' => $this->paymentAccount->bank_name,
                    'qr_code' => $this->paymentAccount->qr_code,
                ];
            }),

            'is_pending' => $this->status === 'pending',
            'is_approved' => $this->status === 'approved',
            'is_rejected' => $this->status === 'rejected',
            'is_re_upload_requested' => $this->status === 're_upload_requested',
            'status_label' => $this->getStatusLabel(),
            'amount_formatted' => number_format($this->amount, 2) . ' ETB',
            'has_screenshot' => !empty($this->screenshot),
            'screenshot_url' => $this->screenshot ? asset('storage/' . $this->screenshot) : null,
        ];
    }

    private function getStatusLabel()
    {
        return match($this->status) {
            'pending' => 'Pending Verification',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            're_upload_requested' => 'Re-upload Requested',
            default => 'Unknown',
        };
    }
}
