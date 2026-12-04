<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorRanking extends BaseModel
{
    protected $fillable = [
        'competitor_id', 'overall_score', 'overall_rank', 'category_breakdown',
        'tier', 'calculated_at',
    ];

    protected $casts = [
        'overall_score' => 'decimal:2',
        'category_breakdown' => 'array',
        'calculated_at' => 'datetime',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
