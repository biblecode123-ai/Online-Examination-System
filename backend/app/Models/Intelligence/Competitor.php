<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competitor extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'website', 'logo', 'country', 'city',
        'founded_year', 'target_market', 'business_model', 'company_size', 'threat_score',
        'threat_level', 'ai_discovered', 'ai_confidence_score', 'status', 'notes',
        'funding_stage', 'total_funding', 'key_investors'
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitorCategory::class, 'category_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(CompetitorProduct::class, 'competitor_id');
    }

    public function apps(): HasMany
    {
        return $this->hasMany(CompetitorApp::class, 'competitor_id');
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(CompetitorSocialAccount::class, 'competitor_id');
    }

    public function content(): HasMany
    {
        return $this->hasMany(CompetitorContent::class, 'competitor_id');
    }

    public function features(): HasMany
    {
        return $this->hasMany(CompetitorFeature::class, 'competitor_id');
    }

    public function pricing(): HasMany
    {
        return $this->hasMany(CompetitorPricing::class, 'competitor_id');
    }
}
