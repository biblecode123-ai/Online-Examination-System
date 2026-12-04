<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\Affiliate\AffiliateVisitor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttributionService
{
    public function __construct(
        protected SettingsService $settings
    ) {}

    /**
     * Attribute a newly registered user to a promoter.
     * This is permanent - never changes after registration.
     */
    public function attributeUser(User $user, ?string $referralCode = null, ?string $visitorId = null): ?AffiliateUserAttribution
    {
        // If already attributed, never change
        $existing = AffiliateUserAttribution::where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        $promoter = null;
        $link = null;
        $attributionModel = $this->settings->get('attribution_model', 'first_click');

        // Strategy 1: Direct referral code from URL
        if ($referralCode) {
            $link = AffiliateReferralLink::where('code', $referralCode)
                ->where('is_active', true)
                ->with('promoter')
                ->first();

            if ($link && $link->promoter && $link->promoter->status === 'active') {
                $promoter = $link->promoter;
            }
        }

        // Strategy 2: Visitor tracking (if no direct referral code)
        if (!$promoter && $visitorId) {
            $visitor = AffiliateVisitor::where('visitor_id', $visitorId)
                ->whereNotNull('promoter_id')
                ->latest('first_visit_at')
                ->first();

            if ($visitor && $visitor->promoter) {
                $promoter = $visitor->promoter;
                $link = $visitor->referralLink;
            }
        }

        // Strategy 3: Check recent clicks (last click attribution)
        if (!$promoter && $visitorId) {
            $click = \App\Models\Affiliate\AffiliateClick::where('visitor_id', $visitorId)
                ->whereNotNull('promoter_id')
                ->latest('clicked_at')
                ->first();

            if ($click && $click->promoter && $click->promoter->status === 'active') {
                $promoter = $click->promoter;
                $link = $click->referralLink;
                $attributionModel = 'last_click';
            }
        }

        if (!$promoter) {
            return null;
        }

        // Create permanent attribution
        try {
            $attribution = DB::transaction(function () use ($user, $promoter, $link, $attributionModel) {
                // Update visitor record if exists
                if ($visitorId ?? null) {
                    AffiliateVisitor::where('visitor_id', $visitorId)
                        ->update([
                            'is_registered' => true,
                            'registered_user_id' => $user->id,
                            'registered_at' => now(),
                        ]);
                }

                return AffiliateUserAttribution::create([
                    'user_id' => $user->id,
                    'promoter_id' => $promoter->id,
                    'referral_link_id' => $link?->id,
                    'attribution_model' => $attributionModel,
                    'source' => $referralCode ? 'referral_link' : 'visitor_tracking',
                    'campaign' => $link?->utm_campaign,
                    'medium' => $link?->utm_medium,
                    'attribution_data' => [
                        'referral_code' => $referralCode,
                        'visitor_id' => $visitorId,
                        'ip' => request()->ip(),
                        'user_agent' => request()->userAgent(),
                    ],
                    'attributed_at' => now(),
                    'is_permanent' => true,
                ]);
            });

            // Record conversion on the link
            if ($link) {
                app(ReferralService::class)->recordConversion($link);
            }

            Log::info('User attributed to affiliate promoter', [
                'user_id' => $user->id,
                'promoter_id' => $promoter->id,
                'model' => $attributionModel,
            ]);

            return $attribution;

        } catch (\Exception $e) {
            Log::error('Failed to attribute user to promoter', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Get the promoter attributed to a user.
     */
    public function getPromoterForUser(int $userId): ?AffiliatePromoter
    {
        $attribution = AffiliateUserAttribution::where('user_id', $userId)
            ->with('promoter')
            ->first();

        return $attribution?->promoter;
    }

    /**
     * Get all users attributed to a promoter.
     */
    public function getUsersForPromoter(string $promoterId, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        return AffiliateUserAttribution::where('promoter_id', $promoterId)
            ->with('user')
            ->orderBy('attributed_at', 'desc')
            ->paginate($perPage);
    }
}
