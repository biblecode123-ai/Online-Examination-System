<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIFeatureRoute extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_feature_routes';

    protected $fillable = [
        'feature',
        'primary_provider_id',
        'primary_model',
        'fallback_provider_id',
        'fallback_model',
        'temperature',
        'top_p',
        'max_tokens',
        'cache_enabled',
        'cache_minutes',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'temperature' => 'decimal:2',
            'top_p' => 'decimal:2',
            'max_tokens' => 'integer',
            'cache_enabled' => 'boolean',
            'cache_minutes' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function primaryProvider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class, 'primary_provider_id');
    }

    public function fallbackProvider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class, 'fallback_provider_id');
    }
}
