<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorScore extends BaseModel
{
    protected $fillable = [
        'competitor_id', 'category', 'score', 'weight', 'rank', 'factors', 'calculated_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'weight' => 'decimal:2',
        'factors' => 'array',
        'calculated_at' => 'datetime',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
