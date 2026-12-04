<?php

namespace App\Models\Affiliate;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateClick extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_clicks';

    protected $fillable = [
        'referral_link_id',
        'promoter_id',
        'visitor_id',
        'session_id',
        'device_type',
        'browser',
        'browser_version',
        'platform',
        'country',
        'city',
        'ip_address',
        'landing_page',
        'referrer_url',
        'user_agent',
        'utm_params',
        'is_unique',
        'is_converted',
        'clicked_at',
    ];

    protected $casts = [
        'utm_params' => 'array',
        'is_unique' => 'boolean',
        'is_converted' => 'boolean',
        'clicked_at' => 'datetime',
    ];

    public function referralLink()
    {
        return $this->belongsTo(AffiliateReferralLink::class, 'referral_link_id');
    }

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }
}
