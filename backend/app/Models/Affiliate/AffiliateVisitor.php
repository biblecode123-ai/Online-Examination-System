<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateVisitor extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_visitors';

    protected $fillable = [
        'visitor_id',
        'promoter_id',
        'referral_link_id',
        'session_id',
        'ip_address',
        'country',
        'device_type',
        'browser',
        'platform',
        'visit_count',
        'page_views',
        'study_minutes',
        'first_visit_at',
        'last_visit_at',
        'is_registered',
        'registered_user_id',
        'registered_at',
    ];

    protected $casts = [
        'visit_count' => 'integer',
        'page_views' => 'integer',
        'study_minutes' => 'integer',
        'is_registered' => 'boolean',
        'first_visit_at' => 'datetime',
        'last_visit_at' => 'datetime',
        'registered_at' => 'datetime',
    ];

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }

    public function referralLink()
    {
        return $this->belongsTo(AffiliateReferralLink::class, 'referral_link_id');
    }

    public function registeredUser()
    {
        return $this->belongsTo(User::class, 'registered_user_id');
    }
}
