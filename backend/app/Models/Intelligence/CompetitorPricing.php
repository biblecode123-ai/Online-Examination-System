<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorPricing extends BaseModel
{
    protected $table = 'competitor_pricing';
    protected $fillable = ['competitor_id', 'plan_name', 'price', 'currency', 'billing_cycle'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(PricingHistory::class, 'pricing_id');
    }
}
