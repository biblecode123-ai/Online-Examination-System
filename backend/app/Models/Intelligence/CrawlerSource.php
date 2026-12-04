<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrawlerSource extends BaseModel
{
    protected $fillable = ['name', 'url', 'crawl_frequency', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function results(): HasMany
    {
        return $this->hasMany(CrawlResult::class, 'source_id');
    }
}
