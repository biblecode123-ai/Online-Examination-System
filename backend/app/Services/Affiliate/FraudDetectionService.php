<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateClick;
use App\Models\Affiliate\AffiliateFraudLog;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class FraudDetectionService
{
    public function __construct(
        protected SettingsService $settings
    ) {}

    /**
     * Scan for potential fraud and log findings.
     */
    public function scan(): array
    {
        $results = [
            'duplicate_ip' => 0,
            'self_referral' => 0,
            'rapid_registration' => 0,
            'total' => 0,
        ];

        // Check 1: Duplicate IP across different attributions
        $results['duplicate_ip'] = $this->checkDuplicateIPs();

        // Check 2: Self-referral (promoter referring themselves)
        $results['self_referral'] = $this->checkSelfReferral();

        // Check 3: Rapid registration from same IP
        $results['rapid_registration'] = $this->checkRapidRegistration();

        $results['total'] = array_sum($results);

        Log::info('Fraud scan completed', $results);
        return $results;
    }

    /**
     * Check for duplicate IP addresses across different user attributions.
     * Uses database-level grouping to avoid loading entire table into memory.
     */
    protected function checkDuplicateIPs(): int
    {
        $count = 0;
        $threshold = 3; // More than 3 users from same IP is suspicious

        // Use raw query to group by IP in JSON attribution_data at DB level
        $duplicates = AffiliateUserAttribution::where('attributed_at', '>=', now()->subDays(7))
            ->whereNotNull('attribution_data')
            ->selectRaw('JSON_UNQUOTE(JSON_EXTRACT(attribution_data, "$.ip")) as ip')
            ->selectRaw('COUNT(*) as user_count')
            ->selectRaw('GROUP_CONCAT(user_id) as user_ids')
            ->selectRaw('GROUP_CONCAT(promoter_id) as promoter_ids')
            ->groupByRaw('JSON_UNQUOTE(JSON_EXTRACT(attribution_data, "$.ip"))')
            ->havingRaw('COUNT(*) >= ? AND JSON_UNQUOTE(JSON_EXTRACT(attribution_data, "$.ip")) IS NOT NULL', [$threshold])
            ->get();

        foreach ($duplicates as $duplicate) {
            $ip = $duplicate->ip;
            if (!$ip || $ip === '127.0.0.1' || $ip === '') {
                continue;
            }

            $userIds = explode(',', $duplicate->user_ids);
            $promoterIds = explode(',', $duplicate->promoter_ids);
            $userCount = $duplicate->user_count;

            // Log fraud for each unique promoter involved
            $uniquePromoterIds = array_unique($promoterIds);
            foreach ($uniquePromoterIds as $index => $promoterId) {
                $this->logFraud(
                    $promoterId,
                    (int) $userIds[$index] ?? null,
                    'duplicate_ip',
                    "IP {$ip} used by {$userCount} users",
                    ['ip' => $ip, 'user_ids' => $userIds],
                    min($userCount * 10, 80),
                    'medium'
                );
            }
            $count++;
        }

        return $count;
    }

    /**
     * Check for self-referral (user who registered as their own promoter).
     * Uses a join query to avoid loading all records into memory.
     */
    protected function checkSelfReferral(): int
    {
        $count = 0;

        // Join attributions with promoters where user_id matches promoter's user_id
        $selfReferrals = AffiliateUserAttribution::query()
            ->join('affiliate_promoters', 'affiliate_user_attributions.promoter_id', '=', 'affiliate_promoters.id')
            ->whereColumn('affiliate_user_attributions.user_id', 'affiliate_promoters.user_id')
            ->select([
                'affiliate_user_attributions.id',
                'affiliate_user_attributions.user_id',
                'affiliate_user_attributions.promoter_id',
                'affiliate_promoters.user_id as promoter_user_id',
            ])
            ->get();

        foreach ($selfReferrals as $attribution) {
            $this->logFraud(
                $attribution->promoter_id,
                $attribution->user_id,
                'self_referral',
                'User is referring themselves',
                ['promoter_user_id' => $attribution->promoter_user_id],
                100,
                'critical'
            );
            $count++;
        }

        return $count;
    }

    /**
     * Check for rapid registration (many registrations in short time).
     */
    protected function checkRapidRegistration(): int
    {
        $count = 0;
        $timeWindow = 10; // minutes
        $maxPerWindow = 5;

        $recentAttributions = AffiliateUserAttribution::where('attributed_at', '>=', now()->subMinutes($timeWindow))
            ->get()
            ->groupBy('promoter_id');

        foreach ($recentAttributions as $promoterId => $group) {
            if ($group->count() > $maxPerWindow) {
                $this->logFraud(
                    $promoterId,
                    null,
                    'rapid_registration',
                    "{$group->count()} registrations in {$timeWindow} minutes",
                    ['registrations' => $group->count(), 'time_window_minutes' => $timeWindow],
                    min($group->count() * 10, 90),
                    'high'
                );
                $count++;
            }
        }

        return $count;
    }

    /**
     * Evaluate a specific click for fraud indicators.
     */
    public function evaluateClick(AffiliateClick $click): float
    {
        $riskScore = 0;

        // Same IP clicking multiple links
        $sameIpClicks = AffiliateClick::where('ip_address', $click->ip_address)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($sameIpClicks > 10) {
            $riskScore += 30;
        }

        // No referrer (could be bot)
        if (empty($click->referrer_url)) {
            $riskScore += 10;
        }

        return min($riskScore, 100);
    }

    /**
     * Log a fraud detection event.
     */
    protected function logFraud(
        ?string $promoterId,
        ?int $userId,
        string $type,
        string $description,
        array $evidence = [],
        float $riskScore = 0,
        string $severity = 'medium'
    ): AffiliateFraudLog {
        return AffiliateFraudLog::create([
            'promoter_id' => $promoterId,
            'user_id' => $userId,
            'type' => $type,
            'severity' => $severity,
            'description' => $description,
            'evidence' => $evidence,
            'risk_score' => $riskScore,
            'status' => 'open',
        ]);
    }
}
