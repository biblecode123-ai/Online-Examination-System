<?php

namespace App\Models\Affiliate;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateWallet extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_wallets';

    protected $fillable = [
        'promoter_id',
        'pending_balance',
        'approved_balance',
        'paid_balance',
        'withdrawable_balance',
        'lifetime_earnings',
        'lifetime_paid',
        'currency',
        'last_calculated_at',
    ];

    protected $casts = [
        'pending_balance' => 'decimal:2',
        'approved_balance' => 'decimal:2',
        'paid_balance' => 'decimal:2',
        'withdrawable_balance' => 'decimal:2',
        'lifetime_earnings' => 'decimal:2',
        'lifetime_paid' => 'decimal:2',
        'last_calculated_at' => 'datetime',
    ];

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }
}
