<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueEstimate extends BaseModel
{
    protected $table = 'revenue_estimates';

    protected $fillable = [
        'competitor_id', 'estimated_min', 'estimated_max', 'estimated_mid',
        'currency', 'confidence_score', 'reasoning', 'source_type',
        'basis_factors', 'estimated_at',
    ];

    protected $casts = [
        'estimated_min' => 'decimal:2',
        'estimated_max' => 'decimal:2',
        'estimated_mid' => 'decimal:2',
        'confidence_score' => 'decimal:2',
        'basis_factors' => 'array',
        'estimated_at' => 'datetime',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
