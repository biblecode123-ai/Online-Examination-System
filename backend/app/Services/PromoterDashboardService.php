<?php

namespace App\Services;

use App\Models\Affiliate\AffiliateClick;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\Affiliate\AffiliateVisitor;
use App\Models\Affiliate\AffiliateWalletTransaction;
use App\Models\User;
use App\Services\Affiliate\AnalyticsService;
use App\Services\Affiliate\AttributionService;
use App\Services\Affiliate\CommissionService;
use Illuminate\Support\Facades\DB;

class PromoterDashboardService
{
    public function __construct(
        protected AnalyticsService $analytics,
        protected AttributionService $attribution,
        protected CommissionService $commission
    ) {}

    /**
     * Get the authenticated promoter's record.
     */
    public function getPromoter(): AffiliatePromoter
    {
        $promoter = AffiliatePromoter::where('user_id', auth()->id())->first();
        if (!$promoter) {
            abort(404, 'You are not registered as a promoter');
        }
        return $promoter;
    }

    /**
     * SECTION 1: Promoter Overview / Summary
     * GET /promoter/dashboard/summary
     */
    public function getSummary(): array
    {
        $promoter = $this->getPromoter();
        $promoterId = $promoter->id;

        $totalClicks = AffiliateClick::where('promoter_id', $promoterId)->count();
        $totalRegistrations = AffiliateUserAttribution::where('promoter_id', $promoterId)->count();
        $convertedUsers = AffiliateUserAttribution::where('promoter_id', $promoterId)
            ->whereHas('user', fn($q) => $q->where('is_premium', true))
            ->count();
        $totalRevenue = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('type', 'premium')
            ->sum('amount');
        $totalCommission = AffiliateCommission::where('promoter_id', $promoterId)->sum('amount');
        $pendingCommission = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'pending')->sum('amount');

        // Monthly trend (last 6 months — registrations)
        $registrationTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $count = AffiliateUserAttribution::where('promoter_id', $promoterId)
                ->whereYear('attributed_at', $date->year)
                ->whereMonth('attributed_at', $date->month)
                ->count();
            $registrationTrend[] = [
                'month' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
                'count' => $count,
            ];
        }

        return [
            'promoter' => [
                'id' => $promoter->id,
                'code' => $promoter->promoter_code,
                'status' => $promoter->status,
                'commission_rate' => $promoter->commission_rate,
            ],
            'total_clicks' => $totalClicks,
            'total_registrations' => $totalRegistrations,
            'converted_users' => $convertedUsers,
            'total_revenue' => round($totalRevenue, 2),
            'total_commission' => round($totalCommission, 2),
            'pending_commission' => round($pendingCommission, 2),
            'registration_trend' => $registrationTrend,
        ];
    }

    /**
     * SECTION 2: Referral Analytics
     * GET /promoter/dashboard/referrals
     */
    public function getReferralAnalytics(): array
    {
        $promoter = $this->getPromoter();
        $promoterId = $promoter->id;

        $totalClicks = AffiliateClick::where('promoter_id', $promoterId)->count();
        // Visitors are unique visitors tracked via the click/visitor system
        $totalVisitors = AffiliateVisitor::where('promoter_id', $promoterId)->count();
        $registeredUsers = AffiliateUserAttribution::where('promoter_id', $promoterId)->count();
        $premiumUsers = AffiliateUserAttribution::where('promoter_id', $promoterId)
            ->whereHas('user', fn($q) => $q->where('is_premium', true))
            ->count();

        // Conversion funnel rates
        $clickToRegister = $totalClicks > 0 ? round(($registeredUsers / $totalClicks) * 100, 1) : 0;
        $premiumConversion = $registeredUsers > 0 ? round(($premiumUsers / $registeredUsers) * 100, 1) : 0;

        // Monthly clicks trend
        $clickTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $count = AffiliateClick::where('promoter_id', $promoterId)
                ->whereYear('clicked_at', $date->year)
                ->whereMonth('clicked_at', $date->month)
                ->count();
            $clickTrend[] = [
                'month' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
                'count' => $count,
            ];
        }

        return [
            'total_clicks' => $totalClicks,
            'total_visitors' => $totalVisitors,
            'registered_users' => $registeredUsers,
            'premium_users' => $premiumUsers,
            'conversion_rate' => $clickToRegister,
            'premium_conversion_rate' => $premiumConversion,
            'click_trend' => $clickTrend,
            'registration_trend' => $this->getRegistrationTrend($promoterId),
        ];
    }

    /**
     * SECTION 3: User List (referred users with details)
     * GET /promoter/dashboard/users
     */
    public function getUserList(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $promoter = $this->getPromoter();
        $query = AffiliateUserAttribution::where('promoter_id', $promoter->id)
            ->with(['user' => function ($q) {
                $q->with('university', 'department');
            }, 'referralLink']);

        // Search by user name or phone
        if (!empty($filters['q'])) {
            $search = $filters['q'];
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        // Filter by subscription status
        if (!empty($filters['subscription'])) {
            if ($filters['subscription'] === 'premium') {
                $query->whereHas('user', fn($q) => $q->where('is_premium', true));
            } elseif ($filters['subscription'] === 'free') {
                $query->whereHas('user', fn($q) => $q->where('is_premium', false));
            }
        }

        $total = $query->count();
        $attributions = $query->orderBy('attributed_at', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $data = $attributions->map(function ($attribution) {
            $user = $attribution->user;
            $revenue = AffiliateCommission::where('promoter_id', $attribution->promoter_id)
                ->where('user_id', $user->id)
                ->sum('amount');

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone_number,
                'university' => $user->getAttribute('university'),
                'university_name' => optional($user->university)->name_en ?? optional($user->university)->name ?? $user->getAttribute('university'),
                'dept_id' => $user->dept_id,
                'department' => $user->dept?->name ?? $user->department,
                'registration_date' => $attribution->attributed_at?->toISOString(),
                'subscription_status' => $user->is_premium ? 'premium' : 'free',
                'is_active' => $user->is_active,
                'revenue_generated' => round((float) $revenue, 2),
                'campaign' => $attribution->campaign,
                'source' => $attribution->source,
            ];
        });

        return [
            'data' => $data->toArray(),
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * SECTION 4: Revenue Analytics
     * GET /promoter/dashboard/revenue
     */
    public function getRevenueAnalytics(): array
    {
        $promoter = $this->getPromoter();
        $promoterId = $promoter->id;

        // Total revenue generated from referred users' premium payments
        $generatedRevenue = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('type', 'premium')
            ->where('status', 'approved')
            ->sum('amount');

        // Total all commissions (ad, premium, bonus)
        $earnedCommission = AffiliateCommission::where('promoter_id', $promoterId)->sum('amount');

        $pendingPayment = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'pending')
            ->sum('amount');

        $approvedAmount = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'approved')
            ->sum('amount');

        $paidAmount = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('status', 'paid')
            ->sum('amount');

        // Monthly earnings for last 12 months
        $monthlyEarnings = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $amount = AffiliateCommission::where('promoter_id', $promoterId)
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->sum('amount');
            $monthlyEarnings[] = [
                'month' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
                'amount' => round((float) $amount, 2),
            ];
        }

        return [
            'commission_rate' => $promoter->commission_rate ?? 10,
            'generated_revenue' => round($generatedRevenue, 2),
            'earned_commission' => round($earnedCommission, 2),
            'pending_payment' => round($pendingPayment, 2),
            'approved_balance' => round($approvedAmount, 2),
            'paid_amount' => round($paidAmount, 2),
            'monthly_earnings' => $monthlyEarnings,
            'total_commissions_count' => AffiliateCommission::where('promoter_id', $promoterId)->count(),
        ];
    }

    /**
     * SECTION 5: Commission History
     * GET /promoter/dashboard/commissions
     */
    public function getCommissionHistory(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $promoter = $this->getPromoter();
        $query = AffiliateCommission::where('promoter_id', $promoter->id);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $total = $query->count();
        $commissions = $query->orderBy('created_at', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $data = $commissions->map(function ($c) {
            $user = User::find($c->user_id);
            return [
                'id' => $c->id,
                'type' => $c->type,
                'amount' => (float) $c->amount,
                'commission_percentage' => $c->commission_percentage,
                'description' => $c->description,
                'status' => $c->status,
                'user_name' => $user?->name,
                'user_email' => $user?->email,
                'created_at' => $c->created_at?->toISOString(),
            ];
        });

        return [
            'data' => $data->toArray(),
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * SECTION 6: Marketing Performance
     * GET /promoter/dashboard/performance
     */
    public function getMarketingPerformance(): array
    {
        $promoter = $this->getPromoter();
        $promoterId = $promoter->id;

        $totalClicks = AffiliateClick::where('promoter_id', $promoterId)->count();
        $totalRegistrations = AffiliateUserAttribution::where('promoter_id', $promoterId)->count();
        $premiumUsers = AffiliateUserAttribution::where('promoter_id', $promoterId)
            ->whereHas('user', fn($q) => $q->where('is_premium', true))
            ->count();
        $totalRevenue = AffiliateCommission::where('promoter_id', $promoterId)
            ->where('type', 'premium')
            ->where('status', 'approved')
            ->sum('amount');

        $conversionRate = $totalClicks > 0 ? round(($totalRegistrations / $totalClicks) * 100, 1) : 0;
        $premiumConversion = $totalRegistrations > 0 ? round(($premiumUsers / $totalRegistrations) * 100, 1) : 0;
        $revenuePerUser = $totalRegistrations > 0 ? round($totalRevenue / $totalRegistrations, 2) : 0;

        // Performance by campaign / source
        $bySource = AffiliateUserAttribution::where('promoter_id', $promoterId)
            ->select('source', DB::raw('COUNT(*) as total_users'))
            ->whereNotNull('source')
            ->groupBy('source')
            ->get()
            ->map(function ($row) use ($promoterId) {
                $premium = AffiliateUserAttribution::where('promoter_id', $promoterId)
                    ->where('source', $row->source)
                    ->whereHas('user', fn($q) => $q->where('is_premium', true))
                    ->count();
                return [
                    'source' => $row->source,
                    'total_users' => (int) $row->total_users,
                    'premium_users' => $premium,
                    'conversion_rate' => $row->total_users > 0 ? round(($premium / $row->total_users) * 100, 1) : 0,
                ];
            });

        return [
            'total_clicks' => $totalClicks,
            'total_registrations' => $totalRegistrations,
            'premium_users' => $premiumUsers,
            'conversion_rate' => $conversionRate,
            'premium_conversion_rate' => $premiumConversion,
            'revenue_per_user' => $revenuePerUser,
            'total_revenue' => round((float) $totalRevenue, 2),
            'by_source' => $bySource,
        ];
    }

    /**
     * Get all dashboard metrics in a single call.
     */
    public function getAllMetrics(): array
    {
        return [
            'summary' => $this->getSummary(),
            'referrals' => $this->getReferralAnalytics(),
            'revenue' => $this->getRevenueAnalytics(),
            'performance' => $this->getMarketingPerformance(),
        ];
    }

    /**
     * Helper: Registration trend for the promoter.
     */
    protected function getRegistrationTrend(string $promoterId): array
    {
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $count = AffiliateUserAttribution::where('promoter_id', $promoterId)
                ->whereYear('attributed_at', $date->year)
                ->whereMonth('attributed_at', $date->month)
                ->count();
            $trend[] = [
                'month' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
                'count' => $count,
            ];
        }
        return $trend;
    }
}
