<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateAdRevenue extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_ad_revenues';

    protected $fillable = [
        'user_id',
        'promoter_id',
        'revenue_date',
        'page_views',
        'rpm',
        'estimated_revenue',
        'commission_rate',
        'commission_amount',
        'currency',
    ];

    protected $casts = [
        'revenue_date' => 'date',
        'page_views' => 'integer',
        'rpm' => 'decimal:4',
        'estimated_revenue' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_amount' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }
}
