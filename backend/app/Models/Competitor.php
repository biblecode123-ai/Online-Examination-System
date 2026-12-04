<?php

namespace App\Models;

class Competitor extends BaseModel
{
    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'website', 'logo', 'country', 'city', 
        'founded_year', 'target_market', 'business_model', 'threat_score', 'threat_level', 
        'ai_discovered', 'ai_confidence_score', 'status', 'notes'
    ];

    public function category()
    {
        return $this->belongsTo(CompetitorCategory::class);
    }

    public function products()
    {
        return $this->hasMany(CompetitorProduct::class);
    }

    public function socialAccounts()
    {
        return $this->hasMany(CompetitorSocialAccount::class);
    }

    public function features()
    {
        return $this->hasMany(CompetitorFeature::class);
    }

    public function reports()
    {
        return $this->hasMany(IntelligenceReport::class);
    }
}
