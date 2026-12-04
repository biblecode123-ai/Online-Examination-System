<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIUsageStatistic extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_usage_statistics';

    protected $fillable = [
        'provider_id',
        'feature',
        'date',
        'total_requests',
        'successful_requests',
        'failed_requests',
        'total_tokens',
        'total_latency_ms',
        'estimated_cost',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'total_requests' => 'integer',
            'successful_requests' => 'integer',
            'failed_requests' => 'integer',
            'total_tokens' => 'integer',
            'total_latency_ms' => 'integer',
            'estimated_cost' => 'decimal:6',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class, 'provider_id');
    }
}
