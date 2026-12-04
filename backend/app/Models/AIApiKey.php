<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AIApiKey extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_api_keys';

    protected $fillable = [
        'provider_id',
        'name',
        'encrypted_api_key',
        'priority',
        'daily_limit',
        'monthly_limit',
        'used_today',
        'used_this_month',
        'remaining_requests',
        'remaining_tokens',
        'failure_count',
        'last_used_at',
        'last_failed_at',
        'cooldown_until',
        'status',
        'is_backup',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_api_key' => 'encrypted',
            'priority' => 'integer',
            'daily_limit' => 'integer',
            'monthly_limit' => 'integer',
            'used_today' => 'integer',
            'used_this_month' => 'integer',
            'remaining_requests' => 'integer',
            'remaining_tokens' => 'integer',
            'failure_count' => 'integer',
            'last_used_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'cooldown_until' => 'datetime',
            'is_backup' => 'boolean',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class, 'provider_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(AIRequestLog::class, 'api_key_id');
    }

    /**
     * Check if the key is currently in cooldown.
     */
    public function isOnCooldown(): bool
    {
        return $this->cooldown_until !== null && $this->cooldown_until->isFuture();
    }

    /**
     * Check if the key has exceeded daily limit.
     */
    public function hasExceededDailyLimit(): bool
    {
        return $this->daily_limit !== null && $this->used_today >= $this->daily_limit;
    }

    /**
     * Check if key is usable.
     */
    public function isUsable(): bool
    {
        return $this->status === 'active'
            && !$this->isOnCooldown()
            && !$this->hasExceededDailyLimit();
    }
}
