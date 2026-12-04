<?php

namespace App\Models\Affiliate;

use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliatePremiumCommission extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_premium_commissions';

    protected $fillable = [
        'user_id',
        'subscription_payment_id',
        'promoter_id',
        'premium_amount',
        'commission_rate',
        'commission_amount',
        'currency',
        'status',
        'paid_at',
    ];

    protected $casts = [
        'premium_amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subscriptionPayment()
    {
        return $this->belongsTo(SubscriptionPayment::class);
    }

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }
}
