<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthMetric extends BaseModel
{
    protected $fillable = [
        'competitor_id', 'metric_type', 'source', 'current_value', 'previous_value',
        'growth_percentage', 'absolute_change', 'period', 'period_start', 'period_end',
        'metadata', 'recorded_at',
    ];

    protected $casts = [
        'current_value' => 'decimal:4',
        'previous_value' => 'decimal:4',
        'growth_percentage' => 'decimal:4',
        'absolute_change' => 'decimal:4',
        'period_start' => 'date',
        'period_end' => 'date',
        'recorded_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
