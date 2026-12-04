<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AIProvider extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_providers';

    protected $fillable = [
        'name',
        'slug',
        'website',
        'category',
        'base_url',
        'default_model',
        'priority',
        'supports_chat',
        'supports_stream',
        'supports_vision',
        'supports_embeddings',
        'supports_audio',
        'supports_image_generation',
        'supports_function_calling',
        'supports_json',
        'enabled',
        'health_status',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'supports_chat' => 'boolean',
            'supports_stream' => 'boolean',
            'supports_vision' => 'boolean',
            'supports_embeddings' => 'boolean',
            'supports_audio' => 'boolean',
            'supports_image_generation' => 'boolean',
            'supports_function_calling' => 'boolean',
            'supports_json' => 'boolean',
            'priority' => 'integer',
        ];
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(AIApiKey::class, 'provider_id');
    }

    public function activeKeys(): HasMany
    {
        return $this->hasMany(AIApiKey::class, 'provider_id')
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('cooldown_until')
                  ->orWhere('cooldown_until', '<=', now());
            })
            ->orderBy('priority')
            ->orderBy('failure_count');
    }

    public function primaryFeatureRoutes(): HasMany
    {
        return $this->hasMany(AIFeatureRoute::class, 'primary_provider_id');
    }

    public function fallbackFeatureRoutes(): HasMany
    {
        return $this->hasMany(AIFeatureRoute::class, 'fallback_provider_id');
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(AIRequestLog::class, 'provider_id');
    }

    public function usageStatistics(): HasMany
    {
        return $this->hasMany(AIUsageStatistic::class, 'provider_id');
    }
}
