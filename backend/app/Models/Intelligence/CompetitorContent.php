<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorContent extends BaseModel
{
    protected $table = 'competitor_content';
    protected $fillable = ['competitor_id', 'title', 'url', 'type'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(ContentTopic::class, 'content_id');
    }
}
