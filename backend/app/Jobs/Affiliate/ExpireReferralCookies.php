<?php

namespace App\Jobs\Affiliate;

use App\Models\Affiliate\AffiliateVisitor;
use App\Services\Affiliate\SettingsService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExpireReferralCookies implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 120;

    public function handle(SettingsService $settings): void
    {
        $lifetime = $settings->getCookieLifetime();
        $cutoff = Carbon::now()->subDays($lifetime);

        Log::info('Expiring old referral cookies', [
            'lifetime_days' => $lifetime,
            'cutoff' => $cutoff->toDateString(),
        ]);

        // Soft-clean old visitors who never registered
        $expiredVisitors = AffiliateVisitor::where('is_registered', false)
            ->where('last_visit_at', '<', $cutoff)
            ->whereNull('registered_user_id')
            ->count();

        // We don't delete the data (for analytics), but we mark them as expired
        // by clearing the promoter association so they can be re-attributed
        AffiliateVisitor::where('is_registered', false)
            ->where('last_visit_at', '<', $cutoff)
            ->whereNull('registered_user_id')
            ->update([
                'promoter_id' => null,
                'referral_link_id' => null,
            ]);

        Log::info('Referral cookies expired', [
            'visitors_cleaned' => $expiredVisitors,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Referral cookie expiration failed', ['error' => $e->getMessage()]);
    }
}
