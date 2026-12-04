<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorApp extends BaseModel
{
    protected $fillable = ['competitor_id', 'name', 'app_store_url', 'play_store_url'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(AppReview::class, 'app_id');
    }
}
