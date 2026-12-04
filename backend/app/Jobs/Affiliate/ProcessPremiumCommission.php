<?php

namespace App\Jobs\Affiliate;

use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\SubscriptionPayment;
use App\Services\Affiliate\CommissionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessPremiumCommission implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    protected int $paymentId;

    public function __construct(int $paymentId)
    {
        $this->paymentId = $paymentId;
    }

    public function handle(CommissionService $commissionService): void
    {
        $payment = SubscriptionPayment::find($this->paymentId);

        if (!$payment) {
            Log::error('Subscription payment not found for premium commission', [
                'payment_id' => $this->paymentId,
            ]);
            return;
        }

        // Find the promoter attributed to this user
        $attribution = AffiliateUserAttribution::where('user_id', $payment->user_id)
            ->with('promoter')
            ->first();

        if (!$attribution || !$attribution->promoter || $attribution->promoter->status !== 'active') {
            Log::info('No active promoter attribution for premium commission', [
                'user_id' => $payment->user_id,
                'payment_id' => $payment->id,
            ]);
            return;
        }

        $commissionService->createFromPremiumPayment($payment, $attribution->promoter_id);

        Log::info('Premium commission processed', [
            'payment_id' => $payment->id,
            'promoter_id' => $attribution->promoter_id,
            'user_id' => $payment->user_id,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Premium commission processing failed', [
            'payment_id' => $this->paymentId,
            'error' => $e->getMessage(),
        ]);
    }
}
