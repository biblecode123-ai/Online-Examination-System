<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIRequestLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_request_logs';

    protected $fillable = [
        'user_id',
        'feature',
        'provider_id',
        'api_key_id',
        'model',
        'request_tokens',
        'response_tokens',
        'total_tokens',
        'latency_ms',
        'status',
        'error_message',
        'cached',
        'estimated_cost',
    ];

    protected function casts(): array
    {
        return [
            'request_tokens' => 'integer',
            'response_tokens' => 'integer',
            'total_tokens' => 'integer',
            'latency_ms' => 'integer',
            'cached' => 'boolean',
            'estimated_cost' => 'decimal:6',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class, 'provider_id');
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(AIApiKey::class, 'api_key_id');
    }
}
