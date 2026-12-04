<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrawlResult extends BaseModel
{
    protected $fillable = ['source_id', 'data', 'crawled_at'];

    protected $casts = [
        'data' => 'array',
        'crawled_at' => 'datetime',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(CrawlerSource::class, 'source_id');
    }
}
