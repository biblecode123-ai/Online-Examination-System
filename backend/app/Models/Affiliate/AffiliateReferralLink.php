<?php

namespace App\Models\Affiliate;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AffiliateReferralLink extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'affiliate_referral_links';

    protected $fillable = [
        'promoter_id',
        'code',
        'url',
        'campaign',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'is_active',
        'click_count',
        'conversion_count',
        'last_click_at',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'click_count' => 'integer',
        'conversion_count' => 'integer',
        'last_click_at' => 'datetime',
    ];

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }

    public function clicks()
    {
        return $this->hasMany(AffiliateClick::class, 'referral_link_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
