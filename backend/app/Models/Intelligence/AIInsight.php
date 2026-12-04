<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIInsight extends BaseModel
{
    protected $table = 'ai_insights';
    protected $fillable = ['competitor_id', 'insight', 'category', 'confidence_score', 'ai_confidence_score', 'source'];

    protected $casts = [
        'confidence_score' => 'decimal:2',
        'ai_confidence_score' => 'decimal:2',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }
}
