<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorSocialAccount extends BaseModel
{
    protected $fillable = ['competitor_id', 'channel_id', 'username', 'account_name', 'url', 'followers', 'following', 'verified', 'last_checked', 'status'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class, 'competitor_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(DigitalChannel::class, 'channel_id');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SocialMetric::class, 'account_id');
    }
}
