<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateReferralLink;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ReferralService
{
    /**
     * Get paginated referral links for a promoter.
     */
    public function getByPromoter(string $promoterId, array $filters = []): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        $query = AffiliateReferralLink::where('promoter_id', $promoterId);

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Create a new referral link for a promoter.
     */
    public function create(string $promoterId, array $data): AffiliateReferralLink
    {
        $code = $data['code'] ?? $this->generateUniqueCode();

        $link = AffiliateReferralLink::create([
            'promoter_id' => $promoterId,
            'code' => $code,
            'url' => $data['url'] ?? $this->buildReferralUrl($code),
            'campaign' => $data['campaign'] ?? null,
            'utm_source' => $data['utm_source'] ?? null,
            'utm_medium' => $data['utm_medium'] ?? null,
            'utm_campaign' => $data['utm_campaign'] ?? null,
            'utm_term' => $data['utm_term'] ?? null,
            'utm_content' => $data['utm_content'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'created_by' => auth()->id(),
        ]);

        return $link;
    }

    /**
     * Find a link by its code.
     */
    public function findByCode(string $code): ?AffiliateReferralLink
    {
        return AffiliateReferralLink::where('code', $code)
            ->where('is_active', true)
            ->with('promoter')
            ->first();
    }

    /**
     * Record a click on a referral link.
     */
    public function recordClick(AffiliateReferralLink $link): void
    {
        $link->increment('click_count');
        $link->update(['last_click_at' => now()]);
    }

    /**
     * Record a conversion on a referral link.
     */
    public function recordConversion(AffiliateReferralLink $link): void
    {
        $link->increment('conversion_count');
    }

    /**
     * Generate a unique link code.
     */
    protected function generateUniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (AffiliateReferralLink::where('code', $code)->exists());

        return $code;
    }

    /**
     * Build the full referral URL.
     */
    protected function buildReferralUrl(string $code): string
    {
        return URL::to('/register?ref=' . $code);
    }
}
