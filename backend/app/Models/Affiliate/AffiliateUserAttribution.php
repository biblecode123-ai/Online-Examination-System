<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateUserAttribution extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_user_attributions';

    protected $fillable = [
        'user_id',
        'promoter_id',
        'referral_link_id',
        'attribution_model',
        'source',
        'campaign',
        'medium',
        'attribution_data',
        'attributed_at',
        'is_permanent',
    ];

    protected $casts = [
        'attribution_data' => 'array',
        'attributed_at' => 'datetime',
        'is_permanent' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }

    public function referralLink()
    {
        return $this->belongsTo(AffiliateReferralLink::class, 'referral_link_id');
    }
}
