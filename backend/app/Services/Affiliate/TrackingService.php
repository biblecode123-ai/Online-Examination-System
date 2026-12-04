<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateClick;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Models\Affiliate\AffiliateVisitor;
use Illuminate\Support\Facades\Log;

class TrackingService
{
    public function __construct(
        protected ReferralService $referralService,
        protected AttributionService $attributionService
    ) {}

    /**
     * Track a referral link click.
     */
    public function trackClick(string $linkCode, array $requestData): ?AffiliateClick
    {
        $link = $this->referralService->findByCode($linkCode);

        if (!$link || !$link->promoter || $link->promoter->status !== 'active') {
            Log::warning('Affiliate click on inactive link/campaign', ['code' => $linkCode]);
            return null;
        }

        $visitorId = $requestData['visitor_id'] ?? $this->generateVisitorId($requestData);
        $ipAddress = $requestData['ip'] ?? request()->ip();
        $userAgent = $requestData['user_agent'] ?? request()->userAgent();

        // Check if this is a unique click from this visitor
        $existingClick = AffiliateClick::where('referral_link_id', $link->id)
            ->where('visitor_id', $visitorId)
            ->first();

        $isUnique = !$existingClick;

        // Geo-location is optional and handled by a separate package if installed.
        // Pass country directly from request data or leave null.
        $location = null;
        $country = $requestData['country'] ?? null;

        $click = AffiliateClick::create([
            'referral_link_id' => $link->id,
            'promoter_id' => $link->promoter_id,
            'visitor_id' => $visitorId,
            'session_id' => $requestData['session_id'] ?? session()->getId(),
            'device_type' => $requestData['device_type'] ?? null,
            'browser' => $requestData['browser'] ?? null,
            'browser_version' => $requestData['browser_version'] ?? null,
            'platform' => $requestData['platform'] ?? null,
            'country' => $country,
            'city' => $requestData['city'] ?? null,
            'ip_address' => $ipAddress,
            'landing_page' => $requestData['landing_page'] ?? url()->current(),
            'referrer_url' => $requestData['referrer'] ?? request()->header('referer'),
            'user_agent' => $userAgent,
            'utm_params' => $this->extractUtmParams($requestData),
            'is_unique' => $isUnique,
            'clicked_at' => now(),
        ]);

        // Update link click count
        $this->referralService->recordClick($link);

        // Track/update visitor
        $this->trackVisitor($visitorId, $link, $requestData, $location);

        return $click;
    }

    /**
     * Track or update an anonymous visitor.
     */
    public function trackVisitor(string $visitorId, AffiliateReferralLink $link, array $data, $location = null): AffiliateVisitor
    {
        $visitor = AffiliateVisitor::firstOrNew(['visitor_id' => $visitorId]);

        if (!$visitor->exists) {
            $visitor->fill([
                'promoter_id' => $link->promoter_id,
                'referral_link_id' => $link->id,
                'session_id' => $data['session_id'] ?? session()->getId(),
                'ip_address' => $data['ip'] ?? request()->ip(),
                'country' => $data['country'] ?? null,
                'device_type' => $data['device_type'] ?? null,
                'browser' => $data['browser'] ?? null,
                'platform' => $data['platform'] ?? null,
                'first_visit_at' => now(),
            ]);
        }

        $visitor->visit_count = ($visitor->visit_count ?? 0) + 1;
        $visitor->last_visit_at = now();
        $visitor->save();

        return $visitor;
    }

    /**
     * Extract UTM parameters from request data.
     */
    protected function extractUtmParams(array $data): array
    {
        $params = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $param) {
            if (!empty($data[$param])) {
                $params[$param] = $data[$param];
            }
        }
        return $params;
    }

    /**
     * Generate a consistent visitor ID from request data.
     */
    protected function generateVisitorId(array $data): string
    {
        $components = [
            $data['ip'] ?? request()->ip(),
            $data['user_agent'] ?? request()->userAgent(),
        ];
        return md5(implode('|', array_filter($components)));
    }
}
