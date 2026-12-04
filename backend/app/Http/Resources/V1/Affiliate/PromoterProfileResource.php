<?php

namespace App\Http\Resources\V1\Affiliate;

use App\Http\Resources\UserResource as BaseUserResource;
use Illuminate\Http\Resources\Json\JsonResource;

class PromoterProfileResource extends JsonResource
{
    /**
     * Transform the promoter resource into an array with full user profile.
     *
     * This resource extends the standard PromoterResource to include
     * the full user profile, wallet details, and platform metrics
     * relevant to the promoter's dashboard.
     */
    public function toArray($request): array
    {
        return [
            // Promoter fields
            'id' => $this->id,
            'promoter_code' => $this->promoter_code,
            'status' => $this->status,
            'payment_email' => $this->payment_email,
            'payment_phone' => $this->payment_phone,
            'payment_method' => $this->payment_method,
            'payment_details' => $this->payment_details,
            'notes' => $this->notes,
            'approved_at' => $this->approved_at,
            'suspended_at' => $this->suspended_at,

            // Full user profile
            'user' => $this->whenLoaded('user', function () {
                return new BaseUserResource($this->user);
            }),

            // Wallet with computed balances
            'wallet' => $this->whenLoaded('wallet', function () {
                return [
                    'id' => $this->wallet->id,
                    'pending_balance' => (float) $this->wallet->pending_balance,
                    'approved_balance' => (float) $this->wallet->approved_balance,
                    'paid_balance' => (float) $this->wallet->paid_balance,
                    'withdrawable_balance' => (float) $this->wallet->withdrawable_balance,
                    'lifetime_earnings' => (float) $this->wallet->lifetime_earnings,
                    'lifetime_paid' => (float) $this->wallet->lifetime_paid,
                ];
            }),

            // Approval metadata
            'approver' => $this->whenLoaded('approver', function () {
                return [
                    'id' => $this->approver->id,
                    'name' => $this->approver->name,
                ];
            }),

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Computed stats (loaded when relation is available)
            'total_referrals' => $this->when($this->relationLoaded('attributions'), function () {
                return $this->attributions->count();
            }),
            'total_commission_earned' => $this->when($this->relationLoaded('commissions'), function () {
                return $this->commissions->whereIn('status', ['approved', 'paid'])->sum('amount');
            }),
        ];
    }
}
