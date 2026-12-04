<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorFeature extends BaseModel
{
    protected $fillable = ['competitor_id', 'name', 'description'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(FeatureChange::class, 'feature_id');
    }
}
