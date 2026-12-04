<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateClick;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\Affiliate\AffiliateWithdrawal;
use Carbon\Carbon;

class AnalyticsService
{
    /**
     * Get affiliate dashboard statistics for a promoter.
     */
    public function promoterDashboard(string $promoterId): array
    {
        $promoter = AffiliatePromoter::with(['wallet', 'user'])->findOrFail($promoterId);
        $wallet = $promoter->wallet;

        $totalReferrals = AffiliateUserAttribution::where('promoter_id', $promoterId)->count();
        $totalClicks = AffiliateClick::where('promoter_id', $promoterId)->count();
        $totalCommissions = AffiliateCommission::where('promoter_id', $promoterId)->count();
        $pendingCommissions = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'pending')->sum('amount');
        $approvedCommissions = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'approved')->sum('amount');

        $thisMonthEarnings = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('created_at', '>=', Carbon::now()->startOfMonth())
            ->sum('amount');

        $thisWeekClicks = AffiliateClick::where('promoter_id', $promoterId)
            ->where('clicked_at', '>=', Carbon::now()->startOfWeek())
            ->count();

        $conversionRate = $totalClicks > 0
            ? round(($totalReferrals / $totalClicks) * 100, 2)
            : 0;

        // Recent commissions
        $recentCommissions = AffiliateCommission::where('promoter_id', $promoterId)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return [
            'promoter' => [
                'id' => $promoter->id,
                'code' => $promoter->promoter_code,
                'status' => $promoter->status,
                'name' => $promoter->user->name,
                'email' => $promoter->user->email,
            ],
            'wallet' => $wallet ? [
                'pending_balance' => (float) $wallet->pending_balance,
                'approved_balance' => (float) $wallet->approved_balance,
                'paid_balance' => (float) $wallet->paid_balance,
                'withdrawable_balance' => (float) $wallet->withdrawable_balance,
                'lifetime_earnings' => (float) $wallet->lifetime_earnings,
                'lifetime_paid' => (float) $wallet->lifetime_paid,
            ] : null,
            'metrics' => [
                'total_referrals' => $totalReferrals,
                'total_clicks' => $totalClicks,
                'conversion_rate' => $conversionRate,
                'this_week_clicks' => $thisWeekClicks,
                'this_month_earnings' => round($thisMonthEarnings, 2),
                'pending_commissions' => round($pendingCommissions, 2),
                'approved_commissions' => round($approvedCommissions, 2),
                'total_commissions' => $totalCommissions,
            ],
            'recent_commissions' => $recentCommissions->map(fn ($c) => [
                'id' => $c->id,
                'type' => $c->type,
                'amount' => (float) $c->amount,
                'status' => $c->status,
                'description' => $c->description,
                'created_at' => $c->created_at,
            ]),
        ];
    }

    /**
     * Get admin-level analytics for all affiliates.
     */
    public function adminOverview(): array
    {
        $totalPromoters = AffiliatePromoter::count();
        $activePromoters = AffiliatePromoter::where('status', 'active')->count();
        $pendingPromoters = AffiliatePromoter::where('status', 'pending')->count();

        $totalReferrals = AffiliateUserAttribution::count();
        $totalClicks = AffiliateClick::count();
        $totalCommissionsAmount = AffiliateCommission::sum('amount');
        $pendingWithdrawals = AffiliateWithdrawal::where('status', 'pending')->sum('amount');

        $thisMonthCommissions = AffiliateCommission::where('created_at', '>=', Carbon::now()->startOfMonth())
            ->sum('amount');

        $topPromoters = AffiliatePromoter::with(['user', 'wallet'])
            ->withCount('attributions')
            ->where('status', 'active')
            ->get()
            ->sortByDesc(fn ($p) => $p->wallet?->lifetime_earnings ?? 0)
            ->take(10)
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->user->name,
                'code' => $p->promoter_code,
                'referrals' => $p->attributions_count,
                'lifetime_earnings' => (float) ($p->wallet?->lifetime_earnings ?? 0),
            ]);

        return [
            'overview' => [
                'total_promoters' => $totalPromoters,
                'active_promoters' => $activePromoters,
                'pending_promoters' => $pendingPromoters,
                'total_referrals' => $totalReferrals,
                'total_clicks' => $totalClicks,
                'total_commissions' => round($totalCommissionsAmount, 2),
                'this_month_commissions' => round($thisMonthCommissions, 2),
                'pending_withdrawals' => round($pendingWithdrawals, 2),
            ],
            'top_promoters' => $topPromoters,
        ];
    }
}
